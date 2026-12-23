<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Exception;

/**
 * Input that can never be valid (HTTP 422 at the edge).
 */
final class InvalidValue extends \InvalidArgumentException {}
