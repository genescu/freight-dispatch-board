<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Query;

use App\Dispatch\Application\Command\Step;

final readonly class ShipmentView
{
    /**
     * @param list<Step> $nextSteps steps the shipment can take now
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $origin,
        public string $destination,
        public int $weightKg,
        public string $status,
        public string $statusLabel,
        public ?string $driverName,
        public ?string $vehiclePlate,
        public ?string $failureReason,
        public string $updatedAt,
        public bool $canAssign,
        public bool $canFail,
        public array $nextSteps,
    ) {}
}
