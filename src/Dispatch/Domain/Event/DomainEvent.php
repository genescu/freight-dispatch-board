<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Event;

use App\Dispatch\Domain\Shipment\ShipmentId;

interface DomainEvent
{
    public function shipmentId(): ShipmentId;

    public function occurredAt(): \DateTimeImmutable;
}
