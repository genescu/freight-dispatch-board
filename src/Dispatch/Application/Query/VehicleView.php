<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Query;

final readonly class VehicleView
{
    public function __construct(
        public string $id,
        public string $plate,
        public int $capacityKg,
        public int $loadKg,
    ) {}

    public function freeKg(): int
    {
        return $this->capacityKg - $this->loadKg;
    }
}
