<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Command;

enum Step: string
{
    case PickUp = 'pick-up';
    case Depart = 'depart';
    case Deliver = 'deliver';

    public function label(): string
    {
        return match ($this) {
            self::PickUp => 'Pick up',
            self::Depart => 'Depart',
            self::Deliver => 'Deliver',
        };
    }
}
