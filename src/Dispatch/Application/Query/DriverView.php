<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Query;

final readonly class DriverView
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $onVehicle,
    ) {}
}
