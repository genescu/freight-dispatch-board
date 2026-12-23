<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Command;

final readonly class AssignShipment
{
    public function __construct(
        public string $shipmentId,
        public string $driverId,
        public string $vehicleId,
    ) {}
}
