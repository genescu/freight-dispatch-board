<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Dispatch\Application\Port\FleetRepository;
use App\Dispatch\Domain\Exception\NotFound;
use App\Dispatch\Domain\Fleet\Driver;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\Vehicle;
use App\Dispatch\Domain\Fleet\VehicleId;

final class InMemoryFleetRepository implements FleetRepository
{
    /**
     * @var array<string, Driver>
     */
    private array $drivers = [];

    /**
     * @var array<string, Vehicle>
     */
    private array $vehicles = [];

    public function driver(DriverId $id): Driver
    {
        return $this->drivers[$id->value] ?? throw NotFound::of('Driver', $id->value);
    }

    public function vehicle(VehicleId $id): Vehicle
    {
        return $this->vehicles[$id->value] ?? throw NotFound::of('Vehicle', $id->value);
    }

    public function drivers(): array
    {
        $drivers = array_values($this->drivers);
        usort($drivers, static fn(Driver $a, Driver $b): int => $a->name() <=> $b->name());

        return $drivers;
    }

    public function vehicles(): array
    {
        $vehicles = array_values($this->vehicles);
        usort($vehicles, static fn(Vehicle $a, Vehicle $b): int => $a->plate() <=> $b->plate());

        return $vehicles;
    }

    public function addDriver(Driver $driver): void
    {
        $this->drivers[$driver->id()->value] = $driver;
    }

    public function addVehicle(Vehicle $vehicle): void
    {
        $this->vehicles[$vehicle->id()->value] = $vehicle;
    }
}
