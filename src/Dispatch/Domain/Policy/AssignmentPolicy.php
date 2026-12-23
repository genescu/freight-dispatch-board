<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Policy;

use App\Dispatch\Domain\Exception\CapacityExceeded;
use App\Dispatch\Domain\Exception\CrewConflict;
use App\Dispatch\Domain\Fleet\Driver;
use App\Dispatch\Domain\Fleet\Vehicle;
use App\Dispatch\Domain\Shipment\Shipment;

/**
 * Rules that need more than one shipment to decide:
 *  - the active load of a vehicle plus the new shipment stays within its capacity;
 *  - a driver drives one vehicle at a time, and a vehicle has one driver at a time.
 */
final class AssignmentPolicy
{
    /**
     * @param list<Shipment> $activeOnVehicle  shipments assigned, picked up or in transit on this vehicle
     * @param list<Shipment> $activeForDriver  shipments assigned, picked up or in transit for this driver
     * @param array<string, string> $plates    vehicle id → plate, for readable messages
     * @param array<string, string> $names     driver id → name, for readable messages
     */
    public function check(
        Shipment $shipment,
        Driver $driver,
        Vehicle $vehicle,
        array $activeOnVehicle,
        array $activeForDriver,
        array $plates = [],
        array $names = [],
    ): void {
        foreach ($activeForDriver as $other) {
            $otherVehicle = $other->vehicleId();
            if ($otherVehicle !== null && ! $otherVehicle->equals($vehicle->id())) {
                throw CrewConflict::driverOnOtherVehicle(
                    $driver->name(),
                    $plates[$otherVehicle->value] ?? $otherVehicle->value,
                );
            }
        }

        $load = 0;
        foreach ($activeOnVehicle as $other) {
            $otherDriver = $other->driverId();
            if ($otherDriver !== null && ! $otherDriver->equals($driver->id())) {
                throw CrewConflict::vehicleWithOtherDriver(
                    $vehicle->plate(),
                    $names[$otherDriver->value] ?? $otherDriver->value,
                );
            }

            $load += $other->weight()->kilograms;
        }

        $capacity = $vehicle->capacity()->kilograms;
        $extra = $shipment->weight()->kilograms;
        if ($load + $extra > $capacity) {
            throw CapacityExceeded::forVehicle($vehicle->plate(), $capacity, $load, $extra);
        }
    }
}
