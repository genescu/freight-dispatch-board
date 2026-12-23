<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Fleet;

use App\Dispatch\Domain\Exception\InvalidValue;
use App\Dispatch\Domain\Shipment\Weight;

class Vehicle
{
    private readonly string $id;

    private readonly string $plate;

    private readonly int $capacityKg;

    public function __construct(VehicleId $id, string $plate, Weight $capacity)
    {
        $plate = strtoupper(trim($plate));
        if (preg_match('/^[A-Z0-9][A-Z0-9 -]{1,14}$/', $plate) !== 1) {
            throw new InvalidValue(\sprintf('"%s" is not a licence plate.', $plate));
        }

        $this->id = $id->value;
        $this->plate = $plate;
        $this->capacityKg = $capacity->kilograms;
    }

    public function id(): VehicleId
    {
        return VehicleId::fromString($this->id);
    }

    public function plate(): string
    {
        return $this->plate;
    }

    public function capacity(): Weight
    {
        return Weight::kilograms($this->capacityKg);
    }
}
