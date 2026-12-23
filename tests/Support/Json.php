<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * Typed access to decoded JSON in tests: every read asserts the shape it expects.
 */
final readonly class Json
{
    /**
     * @param array<mixed> $data
     */
    private function __construct(
        public array $data,
    ) {}

    public static function decode(string $json): self
    {
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($data);

        return new self($data);
    }

    public function string(string $key): string
    {
        $value = $this->data[$key] ?? null;
        Assert::assertIsString($value, $key);

        return $value;
    }

    public function int(string $key): int
    {
        $value = $this->data[$key] ?? null;
        Assert::assertIsInt($value, $key);

        return $value;
    }

    public function at(int|string $key): self
    {
        $value = $this->data[$key] ?? null;
        Assert::assertIsArray($value, (string) $key);

        return new self($value);
    }

    /**
     * @return list<self>
     */
    public function items(): array
    {
        $items = [];
        foreach ($this->data as $key => $item) {
            Assert::assertIsArray($item, (string) $key);
            $items[] = new self($item);
        }

        return $items;
    }

    /**
     * @return list<int|string>
     */
    public function keys(): array
    {
        return array_keys($this->data);
    }

    public function count(): int
    {
        return \count($this->data);
    }

    /**
     * @return list<string>
     */
    public function column(string $key): array
    {
        return array_map(static fn(self $item): string => $item->string($key), $this->items());
    }
}
