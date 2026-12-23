<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Persistence\Doctrine;

use App\Dispatch\Application\Port\FleetRepository;
use App\Dispatch\Domain\Exception\NotFound;
use App\Dispatch\Domain\Fleet\Driver;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\Vehicle;
use App\Dispatch\Domain\Fleet\VehicleId;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineFleetRepository implements FleetRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    public function driver(DriverId $id): Driver
    {
        return $this->entityManager->find(Driver::class, $id->value) ?? throw NotFound::of('Driver', $id->value);
    }

    public function vehicle(VehicleId $id): Vehicle
    {
        return $this->entityManager->find(Vehicle::class, $id->value) ?? throw NotFound::of('Vehicle', $id->value);
    }

    public function drivers(): array
    {
        /** @var list<Driver> */
        return $this->entityManager->getRepository(Driver::class)->findBy([], [
            'name' => 'ASC',
        ]);
    }

    public function vehicles(): array
    {
        /** @var list<Vehicle> */
        return $this->entityManager->getRepository(Vehicle::class)->findBy([], [
            'plate' => 'ASC',
        ]);
    }

    public function addDriver(Driver $driver): void
    {
        $this->entityManager->persist($driver);
        $this->entityManager->flush();
    }

    public function addVehicle(Vehicle $vehicle): void
    {
        $this->entityManager->persist($vehicle);
        $this->entityManager->flush();
    }
}
