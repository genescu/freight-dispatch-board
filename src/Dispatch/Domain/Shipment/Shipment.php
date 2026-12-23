<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Shipment;

use App\Dispatch\Domain\Event\DomainEvent;
use App\Dispatch\Domain\Event\ShipmentCreated;
use App\Dispatch\Domain\Event\ShipmentStatusChanged;
use App\Dispatch\Domain\Exception\IllegalTransition;
use App\Dispatch\Domain\Exception\InvalidValue;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\VehicleId;

/**
 * Aggregate root. Every state change goes through one guarded transition and records a domain event.
 * Fields are scalars so the persistence mapping stays outside the domain.
 */
class Shipment
{
    private const int MAX_REASON_LENGTH = 200;

    private string $id;

    private string $reference;

    private string $origin;

    private string $destination;

    private int $weightKg;

    private ShipmentStatus $status;

    private ?string $driverId = null;

    private ?string $vehicleId = null;

    private ?string $failureReason = null;

    private \DateTimeImmutable $createdAt;

    private \DateTimeImmutable $updatedAt;

    /**
     * Optimistic lock counter, maintained by the persistence layer.
     */
    private int $version = 1;

    /**
     * @var list<DomainEvent>
     */
    private array $events = [];

    private function __construct() {}

    public static function create(
        ShipmentId $id,
        ShipmentReference $reference,
        Route $route,
        Weight $weight,
        \DateTimeImmutable $now,
    ): self {
        $shipment = new self();
        $shipment->id = $id->value;
        $shipment->reference = $reference->value;
        $shipment->origin = $route->origin;
        $shipment->destination = $route->destination;
        $shipment->weightKg = $weight->kilograms;
        $shipment->status = ShipmentStatus::Created;
        $shipment->createdAt = $now;
        $shipment->updatedAt = $now;
        $shipment->events[] = new ShipmentCreated($id, $now);

        return $shipment;
    }

    /**
     * Use AssignmentPolicy first: it checks capacity and crew rules that need other shipments.
     */
    public function assign(DriverId $driver, VehicleId $vehicle, \DateTimeImmutable $now): void
    {
        $this->moveTo(ShipmentStatus::Assigned, $now);
        $this->driverId = $driver->value;
        $this->vehicleId = $vehicle->value;
    }

    public function pickUp(\DateTimeImmutable $now): void
    {
        $this->moveTo(ShipmentStatus::PickedUp, $now);
    }

    public function depart(\DateTimeImmutable $now): void
    {
        $this->moveTo(ShipmentStatus::InTransit, $now);
    }

    public function deliver(\DateTimeImmutable $now): void
    {
        $this->moveTo(ShipmentStatus::Delivered, $now);
    }

    public function fail(string $reason, \DateTimeImmutable $now): void
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            throw new InvalidValue(\sprintf('A failure reason has 1 to %d characters.', self::MAX_REASON_LENGTH));
        }

        $this->moveTo(ShipmentStatus::Failed, $now);
        $this->failureReason = $reason;
    }

    /**
     * @return list<DomainEvent>
     */
    public function releaseEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    public function id(): ShipmentId
    {
        return ShipmentId::fromString($this->id);
    }

    public function reference(): ShipmentReference
    {
        return ShipmentReference::fromString($this->reference);
    }

    public function route(): Route
    {
        return Route::between($this->origin, $this->destination);
    }

    public function weight(): Weight
    {
        return Weight::kilograms($this->weightKg);
    }

    public function status(): ShipmentStatus
    {
        return $this->status;
    }

    public function driverId(): ?DriverId
    {
        return $this->driverId === null ? null : DriverId::fromString($this->driverId);
    }

    public function vehicleId(): ?VehicleId
    {
        return $this->vehicleId === null ? null : VehicleId::fromString($this->vehicleId);
    }

    public function failureReason(): ?string
    {
        return $this->failureReason;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function version(): int
    {
        return $this->version;
    }

    private function moveTo(ShipmentStatus $next, \DateTimeImmutable $now): void
    {
        $from = $this->status;
        if (! $from->canTransitionTo($next)) {
            throw IllegalTransition::between($this->reference, $from, $next);
        }

        $this->status = $next;
        $this->updatedAt = $now;
        $this->events[] = new ShipmentStatusChanged($this->id(), $from, $next, $now);
    }
}
