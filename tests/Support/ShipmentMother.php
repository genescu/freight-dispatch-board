<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\Route;
use App\Dispatch\Domain\Shipment\Shipment;
use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\ShipmentReference;
use App\Dispatch\Domain\Shipment\Weight;

final class ShipmentMother
{
    public static function created(int $number = 1, int $kg = 1_000): Shipment
    {
        return Shipment::create(
            ShipmentId::fromString(Ids::uuid($number)),
            ShipmentReference::fromSequence($number),
            Route::between('Lyon', 'Turin'),
            Weight::kilograms($kg),
            new \DateTimeImmutable('2026-03-02 08:00:00'),
        );
    }

    public static function assigned(int $number, int $kg, int $driver, int $vehicle): Shipment
    {
        $shipment = self::created($number, $kg);
        $shipment->assign(
            DriverId::fromString(Ids::uuid($driver, 'a000')),
            VehicleId::fromString(Ids::uuid($vehicle, 'b000')),
            new \DateTimeImmutable('2026-03-02 08:10:00'),
        );
        $shipment->releaseEvents();

        return $shipment;
    }
}
