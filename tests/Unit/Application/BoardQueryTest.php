<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Dispatch\Application\Command\Step;
use App\Dispatch\Application\Query\BoardColumn;
use App\Dispatch\Application\Query\BoardQuery;
use App\Dispatch\Application\Query\ShipmentView;
use App\Dispatch\Application\Query\VehicleView;
use App\Dispatch\Domain\Fleet\Driver;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\Vehicle;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\ShipmentStatus;
use App\Dispatch\Domain\Shipment\Weight;
use App\Tests\Support\Ids;
use App\Tests\Support\InMemoryFleetRepository;
use App\Tests\Support\InMemoryShipmentRepository;
use App\Tests\Support\ShipmentMother;
use PHPUnit\Framework\TestCase;

final class BoardQueryTest extends TestCase
{
    private InMemoryShipmentRepository $shipments;

    private BoardQuery $query;

    protected function setUp(): void
    {
        $this->shipments = new InMemoryShipmentRepository();
        $fleet = new InMemoryFleetRepository();
        $fleet->addDriver(new Driver(DriverId::fromString(Ids::uuid(1, 'a000')), 'Ana Petrescu'));
        $fleet->addDriver(new Driver(DriverId::fromString(Ids::uuid(2, 'a000')), 'Radu Marin'));
        $fleet->addVehicle(new Vehicle(VehicleId::fromString(Ids::uuid(1, 'b000')), 'FD 101', Weight::kilograms(3_500)));
        $fleet->addVehicle(new Vehicle(VehicleId::fromString(Ids::uuid(2, 'b000')), 'FD 202', Weight::kilograms(12_000)));
        $this->query = new BoardQuery($this->shipments, $fleet);

        $this->shipments->save(ShipmentMother::created(1, 700));
        $this->shipments->save(ShipmentMother::assigned(2, 1_000, 1, 1));
        $picked = ShipmentMother::assigned(3, 1_500, 1, 1);
        $picked->pickUp(new \DateTimeImmutable('2026-03-02 09:00'));
        $this->shipments->save($picked);
        $failed = ShipmentMother::assigned(4, 9_000, 2, 2);
        $failed->fail('Breakdown', new \DateTimeImmutable('2026-03-02 09:30'));
        $this->shipments->save($failed);
    }

    public function testTheBoardHasOneColumnPerStatusInLifeCycleOrder(): void
    {
        $board = $this->query->board();

        self::assertSame(
            ['created', 'assigned', 'picked_up', 'in_transit', 'delivered', 'failed'],
            array_map(static fn(BoardColumn $column): string => $column->status, $board->columns),
        );
        self::assertSame([1, 1, 1, 0, 0, 1], array_map(static fn(BoardColumn $column): int => $column->count(), $board->columns));
        self::assertSame('Picked up', $board->columns[2]->label);
    }

    public function testCardsCarryNamesAndTheNextSteps(): void
    {
        $board = $this->query->board();

        $created = $board->columns[0]->shipments[0];
        self::assertSame('FD-0001', $created->reference);
        self::assertTrue($created->canAssign);
        self::assertFalse($created->canFail);
        self::assertSame([], $created->nextSteps);
        self::assertNull($created->driverName);
        self::assertNull($created->vehiclePlate);

        $assigned = $board->columns[1]->shipments[0];
        self::assertSame('Ana Petrescu', $assigned->driverName);
        self::assertSame('FD 101', $assigned->vehiclePlate);
        self::assertSame([Step::PickUp], $assigned->nextSteps);
        self::assertFalse($assigned->canAssign);
        self::assertTrue($assigned->canFail);

        self::assertSame([Step::Depart], $board->columns[2]->shipments[0]->nextSteps);

        $failed = $board->columns[5]->shipments[0];
        self::assertSame('Breakdown', $failed->failureReason);
        self::assertSame('Failed', $failed->statusLabel);
        self::assertSame('2026-03-02T09:30:00+00:00', $failed->updatedAt);
        self::assertFalse($failed->canFail);
        self::assertSame([], $failed->nextSteps);
    }

    public function testFleetShowsLoadAndWhoIsOnTheRoad(): void
    {
        $board = $this->query->board();

        self::assertSame(['FD 101', 'FD 202'], array_map(static fn(VehicleView $v): string => $v->plate, $board->vehicles));
        self::assertSame(2_500, $board->vehicles[0]->loadKg, 'only active shipments count');
        self::assertSame(1_000, $board->vehicles[0]->freeKg());
        self::assertSame(0, $board->vehicles[1]->loadKg, 'a failed shipment frees the vehicle');
        self::assertSame(12_000, $board->vehicles[1]->capacityKg);

        self::assertSame('Ana Petrescu', $board->drivers[0]->name);
        self::assertSame('FD 101', $board->drivers[0]->onVehicle);
        self::assertSame(Ids::uuid(1, 'a000'), $board->drivers[0]->id);
        self::assertNull($board->drivers[1]->onVehicle);
    }

    public function testOneColumnAndSingleShipments(): void
    {
        $column = $this->query->column(ShipmentStatus::Assigned);
        self::assertSame('assigned', $column->status);
        self::assertSame(['FD-0002'], array_map(static fn(ShipmentView $s): string => $s->reference, $column->shipments));

        self::assertCount(4, $this->query->shipments());
        self::assertSame(['FD-0004'], array_map(static fn(ShipmentView $s): string => $s->reference, $this->query->shipments(ShipmentStatus::Failed)));
        self::assertSame('FD-0003', $this->query->shipment(Ids::uuid(3))->reference);
        self::assertSame(1_500, $this->query->shipment(Ids::uuid(3))->weightKg);
        self::assertSame('Lyon', $this->query->shipment(Ids::uuid(3))->origin);
        self::assertSame('Turin', $this->query->shipment(Ids::uuid(3))->destination);
        self::assertSame('picked_up', $this->query->shipment(Ids::uuid(3))->status);
        self::assertSame(Ids::uuid(3), $this->query->shipment(Ids::uuid(3))->id);
    }
}
