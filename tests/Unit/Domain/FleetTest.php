<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Dispatch\Domain\Exception\InvalidValue;
use App\Dispatch\Domain\Fleet\Driver;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\Vehicle;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\Weight;
use App\Tests\Support\Ids;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FleetTest extends TestCase
{
    public function testDriverKeepsATrimmedName(): void
    {
        $driver = new Driver(DriverId::fromString(Ids::uuid(1)), '  Ana Petrescu ');

        self::assertSame('Ana Petrescu', $driver->name());
        self::assertSame(Ids::uuid(1), $driver->id()->value);
        self::assertSame(80, mb_strlen((new Driver(DriverId::fromString(Ids::uuid(2)), str_repeat('é', 80)))->name()));
    }

    #[TestWith(['  '])]
    #[TestWith(['xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'])]
    public function testDriverNameMustFit(string $name): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A driver name has 1 to 80 characters.');

        new Driver(DriverId::fromString(Ids::uuid(1)), $name);
    }

    public function testVehicleNormalizesThePlate(): void
    {
        $vehicle = new Vehicle(VehicleId::fromString(Ids::uuid(3)), ' fd 104-k ', Weight::kilograms(7_500));

        self::assertSame('FD 104-K', $vehicle->plate());
        self::assertSame(7_500, $vehicle->capacity()->kilograms);
        self::assertSame(Ids::uuid(3), $vehicle->id()->value);
    }

    #[TestWith(['A1'])]
    #[TestWith(['ABCDEFGHIJ12345'])]
    public function testVehiclePlateLengthLimits(string $plate): void
    {
        self::assertSame($plate, (new Vehicle(VehicleId::fromString(Ids::uuid(3)), $plate, Weight::kilograms(1)))->plate());
    }

    #[TestWith(['A'])]
    #[TestWith(['-AB'])]
    #[TestWith(['AB_12'])]
    #[TestWith(['ABCDEFGHIJ123456'])]
    #[TestWith(['XAB 12\n'])]
    public function testVehicleRefusesBadPlates(string $plate): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('is not a licence plate');

        new Vehicle(VehicleId::fromString(Ids::uuid(3)), $plate, Weight::kilograms(1_000));
    }
}
