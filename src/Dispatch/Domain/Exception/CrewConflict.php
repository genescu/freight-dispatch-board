<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Exception;

/**
 * A driver drives one vehicle at a time, and a vehicle has one driver at a time.
 */
final class CrewConflict extends DispatchRuleViolation
{
    public static function driverOnOtherVehicle(string $driver, string $plate): self
    {
        return new self(\sprintf('Driver %s is already on the road with vehicle %s.', $driver, $plate));
    }

    public static function vehicleWithOtherDriver(string $plate, string $driver): self
    {
        return new self(\sprintf('Vehicle %s is already driven by %s.', $plate, $driver));
    }
}
