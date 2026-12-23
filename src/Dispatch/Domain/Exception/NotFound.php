<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Exception;

final class NotFound extends \RuntimeException
{
    public static function of(string $type, string $id): self
    {
        return new self(\sprintf('%s "%s" does not exist.', $type, $id));
    }
}
