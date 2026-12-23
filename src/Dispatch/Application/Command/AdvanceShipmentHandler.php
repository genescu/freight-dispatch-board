<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Command;

use App\Dispatch\Application\Port\EventPublisher;
use App\Dispatch\Application\Port\ShipmentRepository;
use App\Dispatch\Domain\Shipment\ShipmentId;
use Psr\Clock\ClockInterface;

final readonly class AdvanceShipmentHandler
{
    public function __construct(
        private ShipmentRepository $shipments,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    public function __invoke(AdvanceShipment $command): void
    {
        $shipment = $this->shipments->get(ShipmentId::fromString($command->shipmentId));
        $now = $this->clock->now();
        match ($command->step) {
            Step::PickUp => $shipment->pickUp($now),
            Step::Depart => $shipment->depart($now),
            Step::Deliver => $shipment->deliver($now),
        };
        $this->shipments->save($shipment);
        $this->events->publish($shipment->releaseEvents());
    }
}
