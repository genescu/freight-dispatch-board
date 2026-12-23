<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Dispatch\Domain\Shipment\ShipmentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShipmentStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{ShipmentStatus, list<ShipmentStatus>}>
     */
    public static function lifeCycle(): iterable
    {
        yield 'created' => [ShipmentStatus::Created, [ShipmentStatus::Assigned]];
        yield 'assigned' => [ShipmentStatus::Assigned, [ShipmentStatus::PickedUp, ShipmentStatus::Failed]];
        yield 'picked up' => [ShipmentStatus::PickedUp, [ShipmentStatus::InTransit, ShipmentStatus::Failed]];
        yield 'in transit' => [ShipmentStatus::InTransit, [ShipmentStatus::Delivered, ShipmentStatus::Failed]];
        yield 'delivered' => [ShipmentStatus::Delivered, []];
        yield 'failed' => [ShipmentStatus::Failed, []];
    }

    /**
     * @param list<ShipmentStatus> $next
     */
    #[DataProvider('lifeCycle')]
    public function testOnlyTheLifeCycleStepsAreAllowed(ShipmentStatus $from, array $next): void
    {
        self::assertSame($next, $from->allowedNext());
        foreach (ShipmentStatus::cases() as $to) {
            self::assertSame(\in_array($to, $next, true), $from->canTransitionTo($to), $from->value . ' → ' . $to->value);
        }

        self::assertSame($next === [], $from->isFinal());
    }

    public function testActiveMeansAVehicleIsCommitted(): void
    {
        $active = array_values(array_filter(ShipmentStatus::cases(), static fn(ShipmentStatus $s): bool => $s->isActive()));

        self::assertSame([ShipmentStatus::Assigned, ShipmentStatus::PickedUp, ShipmentStatus::InTransit], $active);
    }

    public function testLabelsAreHumanReadable(): void
    {
        self::assertSame(
            ['Created', 'Assigned', 'Picked up', 'In transit', 'Delivered', 'Failed'],
            array_map(static fn(ShipmentStatus $s): string => $s->label(), ShipmentStatus::cases()),
        );
    }
}
