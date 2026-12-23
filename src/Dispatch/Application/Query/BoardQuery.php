<?php

declare(strict_types=1);

namespace App\Dispatch\Application\Query;

use App\Dispatch\Application\Command\Step;
use App\Dispatch\Application\Port\FleetRepository;
use App\Dispatch\Application\Port\ShipmentRepository;
use App\Dispatch\Domain\Shipment\Shipment;
use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\ShipmentStatus;

/**
 * Read side for the board and the API: plain view objects, no entities leave the application layer.
 */
final readonly class BoardQuery
{
    private const array STEP_TARGETS = [
        'pick-up' => ShipmentStatus::PickedUp,
        'depart' => ShipmentStatus::InTransit,
        'deliver' => ShipmentStatus::Delivered,
    ];

    public function __construct(
        private ShipmentRepository $shipments,
        private FleetRepository $fleet,
    ) {}

    public function board(): BoardView
    {
        $shipments = $this->shipments->all();
        [$names, $plates] = $this->lookups();

        $columns = [];
        foreach (ShipmentStatus::cases() as $status) {
            $columns[] = $this->columnFrom($status, $shipments, $names, $plates);
        }

        $loads = [];
        $driverOn = [];
        foreach ($shipments as $shipment) {
            if (! $shipment->status()->isActive()) {
                continue;
            }

            $vehicle = $shipment->vehicleId()?->value;
            $driver = $shipment->driverId()?->value;
            if ($vehicle !== null) {
                $loads[$vehicle] = ($loads[$vehicle] ?? 0) + $shipment->weight()->kilograms;
            }

            if ($driver !== null && $vehicle !== null) {
                $driverOn[$driver] = $plates[$vehicle] ?? null;
            }
        }

        $drivers = [];
        foreach ($this->fleet->drivers() as $driver) {
            $id = $driver->id()->value;
            $drivers[] = new DriverView($id, $driver->name(), $driverOn[$id] ?? null);
        }

        $vehicles = [];
        foreach ($this->fleet->vehicles() as $vehicle) {
            $id = $vehicle->id()->value;
            $vehicles[] = new VehicleView($id, $vehicle->plate(), $vehicle->capacity()->kilograms, $loads[$id] ?? 0);
        }

        return new BoardView($columns, $drivers, $vehicles);
    }

    public function column(ShipmentStatus $status): BoardColumn
    {
        [$names, $plates] = $this->lookups();

        return $this->columnFrom($status, $this->shipments->all($status), $names, $plates);
    }

    /**
     * @return list<ShipmentView>
     */
    public function shipments(?ShipmentStatus $status = null): array
    {
        [$names, $plates] = $this->lookups();

        return array_map(
            fn(Shipment $shipment): ShipmentView => $this->view($shipment, $names, $plates),
            $this->shipments->all($status),
        );
    }

    public function shipment(string $id): ShipmentView
    {
        [$names, $plates] = $this->lookups();

        return $this->view($this->shipments->get(ShipmentId::fromString($id)), $names, $plates);
    }

    /**
     * @param list<Shipment>        $shipments
     * @param array<string, string> $names
     * @param array<string, string> $plates
     */
    private function columnFrom(ShipmentStatus $status, array $shipments, array $names, array $plates): BoardColumn
    {
        $views = [];
        foreach ($shipments as $shipment) {
            if ($shipment->status() === $status) {
                $views[] = $this->view($shipment, $names, $plates);
            }
        }

        return new BoardColumn($status->value, $status->label(), $views);
    }

    /**
     * @param array<string, string> $names
     * @param array<string, string> $plates
     */
    private function view(Shipment $shipment, array $names, array $plates): ShipmentView
    {
        $status = $shipment->status();
        $route = $shipment->route();
        $driver = $shipment->driverId()?->value;
        $vehicle = $shipment->vehicleId()?->value;

        $steps = [];
        foreach (Step::cases() as $step) {
            if ($status->canTransitionTo(self::STEP_TARGETS[$step->value])) {
                $steps[] = $step;
            }
        }

        return new ShipmentView(
            id: $shipment->id()->value,
            reference: $shipment->reference()->value,
            origin: $route->origin,
            destination: $route->destination,
            weightKg: $shipment->weight()->kilograms,
            status: $status->value,
            statusLabel: $status->label(),
            driverName: $driver === null ? null : ($names[$driver] ?? null),
            vehiclePlate: $vehicle === null ? null : ($plates[$vehicle] ?? null),
            failureReason: $shipment->failureReason(),
            updatedAt: $shipment->updatedAt()->format(\DATE_ATOM),
            canAssign: $status->canTransitionTo(ShipmentStatus::Assigned),
            canFail: $status->canTransitionTo(ShipmentStatus::Failed),
            nextSteps: $steps,
        );
    }

    /**
     * @return array{array<string, string>, array<string, string>}
     */
    private function lookups(): array
    {
        $names = [];
        foreach ($this->fleet->drivers() as $driver) {
            $names[$driver->id()->value] = $driver->name();
        }

        $plates = [];
        foreach ($this->fleet->vehicles() as $vehicle) {
            $plates[$vehicle->id()->value] = $vehicle->plate();
        }

        return [$names, $plates];
    }
}
