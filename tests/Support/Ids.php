<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Readable fixed UUIDs for tests: Ids::uuid(7) = 00000000-0000-4000-8000-000000000007.
 */
final class Ids
{
    public static function uuid(int $number, string $block = '8000'): string
    {
        return \sprintf('00000000-0000-4000-%s-%012d', $block, $number);
    }
}
