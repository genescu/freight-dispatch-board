<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Live;

use App\Dispatch\Application\Port\EventPublisher;
use App\Dispatch\Application\Query\BoardQuery;
use App\Dispatch\Domain\Event\DomainEvent;
use App\Dispatch\Domain\Event\ShipmentStatusChanged;
use App\Dispatch\Domain\Shipment\ShipmentStatus;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Twig\Environment;

/**
 * Pushes Turbo Stream fragments to every open board through the Mercure hub: the changed columns, the fleet panel
 * and a short sentence for screen readers. A hub that is down never undoes a stored change; it is logged.
 */
final readonly class MercureBoardPublisher implements EventPublisher
{
    public const string TOPIC = 'dispatch-board';

    public function __construct(
        private HubInterface $hub,
        private BoardQuery $board,
        private Environment $twig,
        private LoggerInterface $logger,
    ) {}

    public function publish(array $events): void
    {
        if ($events === []) {
            return;
        }

        $statuses = [];
        $messages = [];
        foreach ($events as $event) {
            foreach ($this->affected($event) as $status) {
                $statuses[$status->value] = $status;
            }

            $messages[] = $this->sentence($event);
        }

        $html = $this->twig->render('board/_live_update.stream.html.twig', [
            'columns' => array_map($this->board->column(...), array_values($statuses)),
            'fleet' => $this->board->board(),
            'announcement' => implode(' ', $messages),
        ]);

        try {
            $this->hub->publish(new Update(self::TOPIC, $html));
        } catch (\Throwable $exception) {
            $this->logger->warning('Live board update not sent: {message}', [
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return list<ShipmentStatus>
     */
    private function affected(DomainEvent $event): array
    {
        if ($event instanceof ShipmentStatusChanged) {
            return [$event->from, $event->to];
        }

        return [ShipmentStatus::Created];
    }

    private function sentence(DomainEvent $event): string
    {
        $reference = $this->board->shipment($event->shipmentId()->value)->reference;
        if ($event instanceof ShipmentStatusChanged) {
            return \sprintf('%s moved to %s.', $reference, $event->to->label());
        }

        return \sprintf('%s created.', $reference);
    }
}
