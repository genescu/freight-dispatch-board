<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Command;

use App\Dispatch\Application\Port\EventPublisher;
use App\Dispatch\Application\Port\ShipmentRepository;
use App\Dispatch\Domain\Shipment\Route;
use App\Dispatch\Domain\Shipment\Shipment;
use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\Weight;
use Psr\Clock\ClockInterface;

final readonly class CreateShipmentHandler
{
    public function __construct(
        private ShipmentRepository $shipments,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    public function __invoke(CreateShipment $command): ShipmentId
    {
        $shipment = Shipment::create(
            $this->shipments->nextIdentity(),
            $this->shipments->nextReference(),
            Route::between($command->origin, $command->destination),
            Weight::kilograms($command->weightKg),
            $this->clock->now(),
        );
        $this->shipments->save($shipment);
        $this->events->publish($shipment->releaseEvents());

        return $shipment->id();
    }
}
