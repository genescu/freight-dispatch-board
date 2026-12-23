<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Command;

final readonly class FailShipment
{
    public function __construct(
        public string $shipmentId,
        public string $reason,
    ) {}
}
