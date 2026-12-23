<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Query;

final readonly class BoardView
{
    /**
     * @param list<BoardColumn> $columns  one per status, in life-cycle order
     * @param list<DriverView>  $drivers
     * @param list<VehicleView> $vehicles
     */
    public function __construct(
        public array $columns,
        public array $drivers,
        public array $vehicles,
    ) {}
}
