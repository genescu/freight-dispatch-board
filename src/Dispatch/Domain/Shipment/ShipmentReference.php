<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Shipment;

use App\Dispatch\Domain\Exception\InvalidValue;

/**
 * Human-readable shipment number printed on papers and shown on the board, e.g. FD-0042.
 */
final readonly class ShipmentReference implements \Stringable
{
    private function __construct(
        public string $value,
    ) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function fromSequence(int $number): self
    {
        if ($number < 1) {
            throw new InvalidValue('A shipment number starts at 1.');
        }

        return new self(\sprintf('FD-%04d', $number));
    }

    public static function fromString(string $value): self
    {
        if (preg_match('/^FD-\d{4,}$/', $value) !== 1) {
            throw new InvalidValue(\sprintf('"%s" is not a shipment reference.', $value));
        }

        return new self($value);
    }
}
