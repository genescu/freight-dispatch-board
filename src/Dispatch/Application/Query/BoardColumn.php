<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Query;

final readonly class BoardColumn
{
    /**
     * @param list<ShipmentView> $shipments
     */
    public function __construct(
        public string $status,
        public string $label,
        public array $shipments,
    ) {}

    public function count(): int
    {
        return \count($this->shipments);
    }
}
