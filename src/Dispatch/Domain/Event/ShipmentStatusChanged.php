<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Event;

use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\ShipmentStatus;

final readonly class ShipmentStatusChanged implements DomainEvent
{
    public function __construct(
        private ShipmentId $shipmentId,
        public ShipmentStatus $from,
        public ShipmentStatus $to,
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
