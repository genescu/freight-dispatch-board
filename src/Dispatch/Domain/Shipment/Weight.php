<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Shipment;

use App\Dispatch\Domain\Exception\InvalidValue;

final readonly class Weight
{
    /**
     * Heaviest single load a road vehicle in this fleet may take.
     */
    public const int MAX_KG = 40_000;

    private function __construct(
        public int $kilograms,
    ) {}

    public static function kilograms(int $kilograms): self
    {
        if ($kilograms < 1 || $kilograms > self::MAX_KG) {
            throw new InvalidValue(\sprintf('Weight must be between 1 and %d kg, got %d.', self::MAX_KG, $kilograms));
        }

        return new self($kilograms);
    }
}
