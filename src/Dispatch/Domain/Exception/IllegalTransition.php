<?php

declare(strict_types=1);

namespace App\Dispatch\Domain\Exception;

use App\Dispatch\Domain\Shipment\ShipmentStatus;

final class IllegalTransition extends DispatchRuleViolation
{
    public static function between(string $reference, ShipmentStatus $from, ShipmentStatus $to): self
    {
        return new self(\sprintf(
            'Shipment %s cannot move from "%s" to "%s".',
            $reference,
            $from->label(),
            $to->label(),
        ));
    }
}
