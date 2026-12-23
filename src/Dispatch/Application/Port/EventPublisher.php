<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Port;

use App\Dispatch\Domain\Event\DomainEvent;

/**
 * Called after a change is stored; adapters push it to the live board, logs, a message bus.
 */
interface EventPublisher
{
    /**
     * @param list<DomainEvent> $events
     */
    public function publish(array $events): void;
}
