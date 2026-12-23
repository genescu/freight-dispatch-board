<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Clock\ClockInterface;

final readonly class FrozenClock implements ClockInterface
{
    public function __construct(
        private \DateTimeImmutable $now = new \DateTimeImmutable('2026-03-02 12:00:00'),
    ) {}

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }
}
