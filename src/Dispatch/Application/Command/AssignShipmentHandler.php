<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Command;

use App\Dispatch\Application\Port\EventPublisher;
use App\Dispatch\Application\Port\FleetRepository;
use App\Dispatch\Application\Port\ShipmentRepository;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Policy\AssignmentPolicy;
use App\Dispatch\Domain\Shipment\ShipmentId;
use Psr\Clock\ClockInterface;

final readonly class AssignShipmentHandler
{
    public function __construct(
        private ShipmentRepository $shipments,
        private FleetRepository $fleet,
        private EventPublisher $events,
        private ClockInterface $clock,
        private AssignmentPolicy $policy = new AssignmentPolicy(),
    ) {}

    public function __invoke(AssignShipment $command): void
    {
        $shipment = $this->shipments->get(ShipmentId::fromString($command->shipmentId));
        $driver = $this->fleet->driver(DriverId::fromString($command->driverId));
        $vehicle = $this->fleet->vehicle(VehicleId::fromString($command->vehicleId));

        $plates = [];
        foreach ($this->fleet->vehicles() as $known) {
            $plates[$known->id()->value] = $known->plate();
        }

        $names = [];
        foreach ($this->fleet->drivers() as $known) {
            $names[$known->id()->value] = $known->name();
        }

        $this->policy->check(
            $shipment,
            $driver,
            $vehicle,
            $this->shipments->activeOnVehicle($vehicle->id()),
            $this->shipments->activeForDriver($driver->id()),
            $plates,
            $names,
        );
        $shipment->assign($driver->id(), $vehicle->id(), $this->clock->now());
        $this->shipments->save($shipment);
        $this->events->publish($shipment->releaseEvents());
    }
}
