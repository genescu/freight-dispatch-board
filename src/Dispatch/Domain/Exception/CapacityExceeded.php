<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Exception;

final class CapacityExceeded extends DispatchRuleViolation
{
    public static function forVehicle(string $plate, int $capacityKg, int $loadKg, int $extraKg): self
    {
        return new self(\sprintf(
            'Vehicle %s carries %d kg of %d kg; %d kg more does not fit.',
            $plate,
            $loadKg,
            $capacityKg,
            $extraKg,
        ));
    }
}
