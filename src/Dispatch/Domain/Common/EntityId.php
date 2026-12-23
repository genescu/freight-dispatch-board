<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Common;

use App\Dispatch\Domain\Exception\InvalidValue;

/**
 * A UUID in canonical lower-case form; the subclasses keep ids of different entities apart.
 */
abstract readonly class EntityId implements \Stringable
{
    private const string PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    final private function __construct(
        public string $value,
    ) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function fromString(string $value): static
    {
        $normalized = strtolower(trim($value));
        if (preg_match(self::PATTERN, $normalized) !== 1) {
            throw new InvalidValue(\sprintf('"%s" is not a valid id.', $value));
        }

        return new static($normalized);
    }

    public function equals(self $other): bool
    {
        return $other instanceof static && $other->value === $this->value;
    }
}
