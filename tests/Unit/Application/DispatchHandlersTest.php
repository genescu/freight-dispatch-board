<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Dispatch\Application\Command\AdvanceShipment;
use App\Dispatch\Application\Command\AdvanceShipmentHandler;
use App\Dispatch\Application\Command\AssignShipment;
use App\Dispatch\Application\Command\AssignShipmentHandler;
use App\Dispatch\Application\Command\CreateShipment;
use App\Dispatch\Application\Command\CreateShipmentHandler;
use App\Dispatch\Application\Command\FailShipment;
use App\Dispatch\Application\Command\FailShipmentHandler;
use App\Dispatch\Application\Command\Step;
use App\Dispatch\Domain\Event\ShipmentCreated;
use App\Dispatch\Domain\Event\ShipmentStatusChanged;
use App\Dispatch\Domain\Exception\CapacityExceeded;
use App\Dispatch\Domain\Exception\CrewConflict;
use App\Dispatch\Domain\Exception\IllegalTransition;
use App\Dispatch\Domain\Exception\NotFound;
use App\Dispatch\Domain\Fleet\Driver;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\Vehicle;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\ShipmentStatus;
use App\Dispatch\Domain\Shipment\Weight;
use App\Tests\Support\FrozenClock;
use App\Tests\Support\Ids;
use App\Tests\Support\InMemoryFleetRepository;
use App\Tests\Support\InMemoryShipmentRepository;
use App\Tests\Support\RecordingEventPublisher;
use PHPUnit\Framework\TestCase;

final class DispatchHandlersTest extends TestCase
{
    private InMemoryShipmentRepository $shipments;

    private InMemoryFleetRepository $fleet;

    private RecordingEventPublisher $events;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        $this->shipments = new InMemoryShipmentRepository();
        $this->fleet = new InMemoryFleetRepository();
        $this->events = new RecordingEventPublisher();
        $this->clock = new FrozenClock();
        $this->fleet->addDriver(new Driver(DriverId::fromString(Ids::uuid(1, 'a000')), 'Ana Petrescu'));
        $this->fleet->addDriver(new Driver(DriverId::fromString(Ids::uuid(2, 'a000')), 'Radu Marin'));
        $this->fleet->addVehicle(new Vehicle(VehicleId::fromString(Ids::uuid(1, 'b000')), 'FD 101', Weight::kilograms(3_500)));
        $this->fleet->addVehicle(new Vehicle(VehicleId::fromString(Ids::uuid(2, 'b000')), 'FD 202', Weight::kilograms(12_000)));
    }

    public function testCreateStoresAShipmentAndPublishesTheEvent(): void
    {
        $id = $this->create(1_200);

        $shipment = $this->shipments->get($id);
        self::assertSame('FD-0001', $shipment->reference()->value);
        self::assertSame(ShipmentStatus::Created, $shipment->status());
        self::assertEquals($this->clock->now(), $shipment->createdAt());
        self::assertSame(1, $this->shipments->saves);
        self::assertCount(1, $this->events->published);
        self::assertInstanceOf(ShipmentCreated::class, $this->events->published[0]);
    }

    public function testAssignChecksTheRulesThenAssigns(): void
    {
        $id = $this->create(1_200);

        $this->assign($id, 1, 1);

        $shipment = $this->shipments->get($id);
        self::assertSame(ShipmentStatus::Assigned, $shipment->status());
        self::assertSame(Ids::uuid(1, 'a000'), $shipment->driverId()?->value);
        self::assertSame(Ids::uuid(1, 'b000'), $shipment->vehicleId()?->value);
        self::assertSame(2, $this->shipments->saves);
        $last = $this->events->published[1] ?? null;
        self::assertInstanceOf(ShipmentStatusChanged::class, $last);
        self::assertSame(ShipmentStatus::Assigned, $last->to);
    }

    public function testAssignRefusesAnOverloadAndStoresNothing(): void
    {
        $first = $this->create(2_000);
        $this->assign($first, 1, 1);
        $second = $this->create(1_501);

        try {
            $this->assign($second, 1, 1);
            self::fail('capacity must be checked');
        } catch (CapacityExceeded $exceeded) {
            self::assertSame('Vehicle FD 101 carries 2000 kg of 3500 kg; 1501 kg more does not fit.', $exceeded->getMessage());
        }

        self::assertSame(ShipmentStatus::Created, $this->shipments->get($second)->status());
        self::assertSame(3, $this->shipments->saves);
        self::assertCount(3, $this->events->published);
    }

    public function testAssignNamesTheCrewInConflicts(): void
    {
        $first = $this->create(100);
        $this->assign($first, 1, 1);
        $second = $this->create(100);

        $this->expectException(CrewConflict::class);
        $this->expectExceptionMessageIsOrContains('Driver Ana Petrescu is already on the road with vehicle FD 101.');

        $this->assign($second, 1, 2);
    }

    public function testAssignNamesTheOtherDriver(): void
    {
        $first = $this->create(100);
        $this->assign($first, 1, 1);
        $second = $this->create(100);

        $this->expectException(CrewConflict::class);
        $this->expectExceptionMessageIsOrContains('Vehicle FD 101 is already driven by Ana Petrescu.');

        $this->assign($second, 2, 1);
    }

    public function testAFinishedShipmentFreesTheVehicle(): void
    {
        $first = $this->create(3_000);
        $this->assign($first, 1, 1);
        $this->failShipment($first, 'Breakdown');
        $second = $this->create(3_000);

        $this->assign($second, 2, 1);

        self::assertSame(ShipmentStatus::Assigned, $this->shipments->get($second)->status());
    }

    public function testAdvanceWalksTheLifeCycle(): void
    {
        $id = $this->create(500);
        $this->assign($id, 1, 1);
        $handler = new AdvanceShipmentHandler($this->shipments, $this->events, $this->clock);

        $handler(new AdvanceShipment($id->value, Step::PickUp));
        self::assertSame(ShipmentStatus::PickedUp, $this->shipments->get($id)->status());
        $handler(new AdvanceShipment($id->value, Step::Depart));
        self::assertSame(ShipmentStatus::InTransit, $this->shipments->get($id)->status());
        $handler(new AdvanceShipment($id->value, Step::Deliver));
        self::assertSame(ShipmentStatus::Delivered, $this->shipments->get($id)->status());
        self::assertSame(5, $this->shipments->saves);
        self::assertCount(5, $this->events->published);
    }

    public function testAdvanceRefusesASkippedStep(): void
    {
        $id = $this->create(500);

        $this->expectException(IllegalTransition::class);

        (new AdvanceShipmentHandler($this->shipments, $this->events, $this->clock))(new AdvanceShipment($id->value, Step::Deliver));
    }

    public function testFailStoresTheReason(): void
    {
        $id = $this->create(500);
        $this->assign($id, 1, 1);

        $this->failShipment($id, 'Consignee closed');

        self::assertSame('Consignee closed', $this->shipments->get($id)->failureReason());
        self::assertSame(3, $this->shipments->saves);
        self::assertCount(3, $this->events->published);
    }

    public function testUnknownIdsAreReported(): void
    {
        $id = $this->create(500);

        $this->expectException(NotFound::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('Driver "%s" does not exist.', Ids::uuid(9, 'a000')));

        $this->assign($id, 9, 1);
    }

    public function testStepLabels(): void
    {
        self::assertSame(['Pick up', 'Depart', 'Deliver'], array_map(static fn(Step $s): string => $s->label(), Step::cases()));
    }

    private function create(int $kg): ShipmentId
    {
        return (new CreateShipmentHandler($this->shipments, $this->events, $this->clock))(
            new CreateShipment('Lyon', 'Turin', $kg),
        );
    }

    private function assign(ShipmentId $id, int $driver, int $vehicle): void
    {
        (new AssignShipmentHandler($this->shipments, $this->fleet, $this->events, $this->clock))(
            new AssignShipment($id->value, Ids::uuid($driver, 'a000'), Ids::uuid($vehicle, 'b000')),
        );
    }

    private function failShipment(ShipmentId $id, string $reason): void
    {
        (new FailShipmentHandler($this->shipments, $this->events, $this->clock))(new FailShipment($id->value, $reason));
    }
}
