<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Exception;

/**
 * A business rule refused the change (HTTP 409 at the edge).
 */
abstract class DispatchRuleViolation extends \DomainException {}
