<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Dispatch\Application\Query\BoardQuery;
use App\Dispatch\Domain\Event\ShipmentStatusChanged;
use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\ShipmentStatus;
use App\Dispatch\Infrastructure\Live\MercureBoardPublisher;
use Psr\Log\AbstractLogger;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\Update;
use Twig\Environment;

final class MercureBoardPublisherTest extends DatabaseTestCase
{
    /**
     * @var list<Update>
     */
    private array $updates = [];

    /**
     * @var list<string>
     */
    private array $warnings = [];

    public function testAStatusChangeReplacesBothColumnsTheFleetAndTellsScreenReaders(): void
    {
        $query = self::getContainer()->get(BoardQuery::class);
        $shipment = $query->shipments(ShipmentStatus::InTransit)[0];

        $this->publisher(fn(Update $update): string => $this->record($update))->publish([
            new ShipmentStatusChanged(ShipmentId::fromString($shipment->id), ShipmentStatus::PickedUp, ShipmentStatus::InTransit, new \DateTimeImmutable()),
        ]);

        self::assertCount(1, $this->updates);
        self::assertSame([MercureBoardPublisher::TOPIC], $this->updates[0]->getTopics());
        $html = $this->updates[0]->getData();
        self::assertStringContainsString('<turbo-stream action="replace" target="column-picked_up">', $html);
        self::assertStringContainsString('<turbo-stream action="replace" target="column-in_transit">', $html);
        self::assertStringNotContainsString('target="column-created"', $html);
        self::assertStringContainsString('<turbo-stream action="replace" target="fleet">', $html);
        self::assertStringContainsString($shipment->reference . ' moved to In transit.', $html);
    }

    public function testNothingIsSentWithoutEvents(): void
    {
        $this->publisher(fn(Update $update): string => $this->record($update))->publish([]);

        self::assertSame([], $this->updates);
    }

    public function testAHubThatIsDownIsLoggedNotThrown(): void
    {
        $shipment = self::getContainer()->get(BoardQuery::class)->shipments()[0];

        $this->publisher(static fn(): string => throw new \RuntimeException('hub unreachable'))->publish([
            new ShipmentStatusChanged(ShipmentId::fromString($shipment->id), ShipmentStatus::Created, ShipmentStatus::Assigned, new \DateTimeImmutable()),
        ]);

        self::assertSame(['Live board update not sent: hub unreachable'], $this->warnings);
    }

    private function record(Update $update): string
    {
        $this->updates[] = $update;

        return 'id';
    }

    /**
     * @param callable(Update): string $publish
     */
    private function publisher(callable $publish): MercureBoardPublisher
    {
        $warnings = &$this->warnings;
        $logger = new class($warnings) extends AbstractLogger {
            /**
             * @param list<string> $warnings
             */
            public function __construct(
                private array &$warnings
            ) {}

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $detail = $context['message'] ?? '';
                $this->warnings[] = str_replace('{message}', \is_string($detail) ? $detail : '', (string) $message);
            }
        };

        return new MercureBoardPublisher(
            new MockHub('http://hub.test/.well-known/mercure', new StaticTokenProvider('test'), $publish),
            self::getContainer()->get(BoardQuery::class),
            self::getContainer()->get(Environment::class),
            $logger,
        );
    }
}
