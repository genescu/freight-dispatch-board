<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Fleet;

use App\Dispatch\Domain\Exception\InvalidValue;

class Driver
{
    private readonly string $id;

    private readonly string $name;

    public function __construct(DriverId $id, string $name)
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new InvalidValue('A driver name has 1 to 80 characters.');
        }

        $this->id = $id->value;
        $this->name = $name;
    }

    public function id(): DriverId
    {
        return DriverId::fromString($this->id);
    }

    public function name(): string
    {
        return $this->name;
    }
}
