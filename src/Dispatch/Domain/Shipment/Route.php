<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Shipment;

use App\Dispatch\Domain\Exception\InvalidValue;

final readonly class Route
{
    private const int MIN_LENGTH = 2;

    private const int MAX_LENGTH = 60;

    private function __construct(
        public string $origin,
        public string $destination,
    ) {}

    public static function between(string $origin, string $destination): self
    {
        $origin = self::place($origin, 'Origin');
        $destination = self::place($destination, 'Destination');
        if (mb_strtolower($origin) === mb_strtolower($destination)) {
            throw new InvalidValue('Origin and destination must be different places.');
        }

        return new self($origin, $destination);
    }

    private static function place(string $value, string $field): string
    {
        $value = trim($value);
        $length = mb_strlen($value);
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new InvalidValue(\sprintf(
                '%s must be %d to %d characters long.',
                $field,
                self::MIN_LENGTH,
                self::MAX_LENGTH,
            ));
        }

        return $value;
    }
}
