<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Dispatch\Domain\Event\DomainEvent;
use App\Dispatch\Domain\Event\ShipmentCreated;
use App\Dispatch\Domain\Event\ShipmentStatusChanged;
use App\Dispatch\Domain\Exception\IllegalTransition;
use App\Dispatch\Domain\Exception\InvalidValue;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\ShipmentStatus;
use App\Tests\Support\Ids;
use App\Tests\Support\ShipmentMother;
use PHPUnit\Framework\TestCase;

final class ShipmentTest extends TestCase
{
    public function testANewShipmentIsCreatedAndSaysSo(): void
    {
        $shipment = ShipmentMother::created(7, 2_400);

        self::assertSame(ShipmentStatus::Created, $shipment->status());
        self::assertSame('FD-0007', $shipment->reference()->value);
        self::assertSame(Ids::uuid(7), $shipment->id()->value);
        self::assertSame('Lyon', $shipment->route()->origin);
        self::assertSame('Turin', $shipment->route()->destination);
        self::assertSame(2_400, $shipment->weight()->kilograms);
        self::assertNull($shipment->driverId());
        self::assertNull($shipment->vehicleId());
        self::assertNull($shipment->failureReason());
        self::assertSame(1, $shipment->version());
        self::assertEquals($shipment->createdAt(), $shipment->updatedAt());

        $events = $shipment->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(ShipmentCreated::class, $events[0]);
        self::assertTrue($events[0]->shipmentId()->equals($shipment->id()));
        self::assertEquals(new \DateTimeImmutable('2026-03-02 08:00:00'), $events[0]->occurredAt());
        self::assertSame([], $shipment->releaseEvents(), 'events are released once');
    }

    public function testTheHappyPathRecordsEveryStep(): void
    {
        $shipment = ShipmentMother::created();
        $shipment->releaseEvents();
        $driver = DriverId::fromString(Ids::uuid(1, 'a000'));
        $vehicle = VehicleId::fromString(Ids::uuid(1, 'b000'));

        $shipment->assign($driver, $vehicle, new \DateTimeImmutable('2026-03-02 09:00'));
        $shipment->pickUp(new \DateTimeImmutable('2026-03-02 10:00'));
        $shipment->depart(new \DateTimeImmutable('2026-03-02 10:30'));
        $shipment->deliver(new \DateTimeImmutable('2026-03-02 18:00'));

        self::assertSame(ShipmentStatus::Delivered, $shipment->status());
        self::assertTrue($driver->equals($shipment->driverId() ?? self::fail('driver')));
        self::assertTrue($vehicle->equals($shipment->vehicleId() ?? self::fail('vehicle')));
        self::assertEquals(new \DateTimeImmutable('2026-03-02 18:00'), $shipment->updatedAt());

        $steps = array_map(
            static fn(DomainEvent $event): string => $event instanceof ShipmentStatusChanged
                ? $event->from->value . '>' . $event->to->value . '@' . $event->occurredAt()->format('H:i')
                : 'other',
            $shipment->releaseEvents(),
        );
        self::assertSame([
            'created>assigned@09:00',
            'assigned>picked_up@10:00',
            'picked_up>in_transit@10:30',
            'in_transit>delivered@18:00',
        ], $steps);
    }

    public function testAShipmentCannotSkipSteps(): void
    {
        $shipment = ShipmentMother::created(3);

        $this->expectException(IllegalTransition::class);
        $this->expectExceptionMessageIsOrContains('Shipment FD-0003 cannot move from "Created" to "Picked up".');

        $shipment->pickUp(new \DateTimeImmutable());
    }

    public function testARefusedStepChangesNothing(): void
    {
        $shipment = ShipmentMother::assigned(1, 500, 1, 1);
        $before = $shipment->updatedAt();

        try {
            $shipment->deliver(new \DateTimeImmutable('2030-01-01'));
            self::fail('deliver must be refused');
        } catch (IllegalTransition) {
        }

        self::assertSame(ShipmentStatus::Assigned, $shipment->status());
        self::assertSame($before, $shipment->updatedAt());
        self::assertSame([], $shipment->releaseEvents());
    }

    public function testAnAssignedShipmentCannotBeAssignedAgain(): void
    {
        $shipment = ShipmentMother::assigned(1, 500, 1, 1);

        $this->expectException(IllegalTransition::class);

        $shipment->assign(DriverId::fromString(Ids::uuid(2, 'a000')), VehicleId::fromString(Ids::uuid(2, 'b000')), new \DateTimeImmutable());
    }

    public function testARefusedAssignmentKeepsTheCrew(): void
    {
        $shipment = ShipmentMother::assigned(1, 500, 1, 1);

        try {
            $shipment->assign(DriverId::fromString(Ids::uuid(2, 'a000')), VehicleId::fromString(Ids::uuid(2, 'b000')), new \DateTimeImmutable());
        } catch (IllegalTransition) {
        }

        self::assertSame(Ids::uuid(1, 'a000'), $shipment->driverId()?->value);
        self::assertSame(Ids::uuid(1, 'b000'), $shipment->vehicleId()?->value);
    }

    public function testAShipmentOnItsWayCanFailWithAReason(): void
    {
        $shipment = ShipmentMother::assigned(1, 500, 1, 1);
        $shipment->pickUp(new \DateTimeImmutable('2026-03-02 10:00'));
        $shipment->releaseEvents();

        $shipment->fail('  Road closed after a landslide  ', new \DateTimeImmutable('2026-03-02 11:00'));

        self::assertSame(ShipmentStatus::Failed, $shipment->status());
        self::assertSame('Road closed after a landslide', $shipment->failureReason());
        $event = $shipment->releaseEvents()[0];
        self::assertInstanceOf(ShipmentStatusChanged::class, $event);
        self::assertSame(ShipmentStatus::PickedUp, $event->from);
        self::assertSame(ShipmentStatus::Failed, $event->to);
    }

    public function testAFailureNeedsAReason(): void
    {
        $shipment = ShipmentMother::assigned(1, 500, 1, 1);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A failure reason has 1 to 200 characters.');

        $shipment->fail('   ', new \DateTimeImmutable());
    }

    public function testAFailureReasonHasALimit(): void
    {
        $shipment = ShipmentMother::assigned(1, 500, 1, 1);
        $shipment->fail(str_repeat('ä', 200), new \DateTimeImmutable());
        self::assertSame(200, mb_strlen((string) $shipment->failureReason()));

        $other = ShipmentMother::assigned(2, 500, 1, 1);
        $this->expectException(InvalidValue::class);
        $other->fail(str_repeat('a', 201), new \DateTimeImmutable());
    }

    public function testAnUnassignedShipmentCannotFail(): void
    {
        $shipment = ShipmentMother::created();

        $this->expectException(IllegalTransition::class);
        $this->expectExceptionMessageIsOrContains('cannot move from "Created" to "Failed"');

        $shipment->fail('Customer cancelled', new \DateTimeImmutable());
    }

    public function testARefusedFailureKeepsNoReason(): void
    {
        $shipment = ShipmentMother::created();

        try {
            $shipment->fail('Customer cancelled', new \DateTimeImmutable());
        } catch (IllegalTransition) {
        }

        self::assertNull($shipment->failureReason());
    }
}
