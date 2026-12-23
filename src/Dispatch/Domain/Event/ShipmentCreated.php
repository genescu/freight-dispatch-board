<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Event;

use App\Dispatch\Domain\Shipment\ShipmentId;

final readonly class ShipmentCreated implements DomainEvent
{
    public function __construct(
        private ShipmentId $shipmentId,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function shipmentId(): ShipmentId
    {
        return $this->shipmentId;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
