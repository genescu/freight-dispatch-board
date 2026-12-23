<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Port;

use App\Dispatch\Domain\Exception\NotFound;
use App\Dispatch\Domain\Fleet\Driver;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\Vehicle;
use App\Dispatch\Domain\Fleet\VehicleId;

interface FleetRepository
{
    /**
     * @throws NotFound
     */
    public function driver(DriverId $id): Driver;

    /**
     * @throws NotFound
     */
    public function vehicle(VehicleId $id): Vehicle;

    /**
     * @return list<Driver> sorted by name
     */
    public function drivers(): array;

    /**
     * @return list<Vehicle> sorted by plate
     */
    public function vehicles(): array;

    public function addDriver(Driver $driver): void;

    public function addVehicle(Vehicle $vehicle): void;
}
