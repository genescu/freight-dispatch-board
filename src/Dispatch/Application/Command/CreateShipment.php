<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Command;

final readonly class CreateShipment
{
    public function __construct(
        public string $origin,
        public string $destination,
        public int $weightKg,
    ) {}
}
