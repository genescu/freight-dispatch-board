<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Dispatch\Application\Port\EventPublisher;
use App\Dispatch\Domain\Event\DomainEvent;

final class RecordingEventPublisher implements EventPublisher
{
    /**
     * @var list<DomainEvent>
     */
    public array $published = [];

    public function publish(array $events): void
    {
        foreach ($events as $event) {
            $this->published[] = $event;
        }
    }
}
