<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Dispatch\Application\Port\ShipmentRepository;
use App\Dispatch\Domain\Exception\NotFound;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\Shipment;
use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\ShipmentReference;
use App\Dispatch\Domain\Shipment\ShipmentStatus;

final class InMemoryShipmentRepository implements ShipmentRepository
{
    /**
     * @var array<string, Shipment>
     */
    private array $items = [];

    private int $sequence = 0;

    private int $ids = 0;

    public int $saves = 0;

    public function nextIdentity(): ShipmentId
    {
        ++$this->ids;

        return ShipmentId::fromString(\sprintf('00000000-0000-4000-8000-%012d', $this->ids));
    }

    public function nextReference(): ShipmentReference
    {
        return ShipmentReference::fromSequence(++$this->sequence);
    }

    public function get(ShipmentId $id): Shipment
    {
        return $this->items[$id->value] ?? throw NotFound::of('Shipment', $id->value);
    }

    public function save(Shipment $shipment): void
    {
        ++$this->saves;
        $this->items[$shipment->id()->value] = $shipment;
    }

    public function all(?ShipmentStatus $status = null): array
    {
        $all = array_values(array_reverse($this->items));

        return $status instanceof ShipmentStatus ? array_values(array_filter(
            $all,
            static fn(Shipment $shipment): bool => $shipment->status() === $status,
        )) : $all;
    }

    public function activeOnVehicle(VehicleId $vehicle): array
    {
        return array_values(array_filter(
            $this->items,
            static fn(Shipment $s): bool => $s->status()->isActive() && $s->vehicleId()?->equals($vehicle) === true,
        ));
    }

    public function activeForDriver(DriverId $driver): array
    {
        return array_values(array_filter(
            $this->items,
            static fn(Shipment $s): bool => $s->status()->isActive() && $s->driverId()?->equals($driver) === true,
        ));
    }
}
