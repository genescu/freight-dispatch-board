<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Command;

/**
 * Moves a shipment one step along its road: pick up, depart, deliver.
 */
final readonly class AdvanceShipment
{
    public function __construct(
        public string $shipmentId,
        public Step $step,
    ) {}
}
