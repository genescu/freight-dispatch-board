<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Port;

use App\Dispatch\Domain\Exception\NotFound;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\Shipment;
use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\ShipmentReference;
use App\Dispatch\Domain\Shipment\ShipmentStatus;

interface ShipmentRepository
{
    public function nextIdentity(): ShipmentId;

    public function nextReference(): ShipmentReference;

    /**
     * @throws NotFound
     */
    public function get(ShipmentId $id): Shipment;

    /**
     * Persists the shipment. A concurrent change of the same shipment fails with ConcurrentChange.
     */
    public function save(Shipment $shipment): void;

    /**
     * @return list<Shipment> newest first
     */
    public function all(?ShipmentStatus $status = null): array;

    /**
     * @return list<Shipment>
     */
    public function activeOnVehicle(VehicleId $vehicle): array;

    /**
     * @return list<Shipment>
     */
    public function activeForDriver(DriverId $driver): array;
}
