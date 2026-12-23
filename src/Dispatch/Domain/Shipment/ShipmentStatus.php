<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Shipment;

/**
 * Life cycle of a shipment: created → assigned → picked up → in transit → delivered.
 * Any shipment that is on its way (assigned, picked up, in transit) can fail.
 */
enum ShipmentStatus: string
{
    case Created = 'created';
    case Assigned = 'assigned';
    case PickedUp = 'picked_up';
    case InTransit = 'in_transit';
    case Delivered = 'delivered';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::Assigned => 'Assigned',
            self::PickedUp => 'Picked up',
            self::InTransit => 'In transit',
            self::Delivered => 'Delivered',
            self::Failed => 'Failed',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Created => [self::Assigned],
            self::Assigned => [self::PickedUp, self::Failed],
            self::PickedUp => [self::InTransit, self::Failed],
            self::InTransit => [self::Delivered, self::Failed],
            self::Delivered, self::Failed => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return \in_array($next, $this->allowedNext(), true);
    }

    /**
     * Active = a vehicle and a driver are committed to the shipment.
     */
    public function isActive(): bool
    {
        return \in_array($this, [self::Assigned, self::PickedUp, self::InTransit], true);
    }

    public function isFinal(): bool
    {
        return $this->allowedNext() === [];
    }
}
