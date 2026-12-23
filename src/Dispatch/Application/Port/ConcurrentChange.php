<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Port;

/**
 * Someone else changed the same shipment in the meantime (HTTP 409 at the edge).
 */
final class ConcurrentChange extends \RuntimeException {}
