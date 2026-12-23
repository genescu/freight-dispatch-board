<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Dispatch\Application\Port\ConcurrentChange;
use App\Dispatch\Application\Port\FleetRepository;
use App\Dispatch\Application\Port\ShipmentRepository;
use App\Dispatch\Domain\Exception\NotFound;
use App\Dispatch\Domain\Shipment\Route;
use App\Dispatch\Domain\Shipment\Shipment;
use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\ShipmentStatus;
use App\Dispatch\Domain\Shipment\Weight;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineShipmentRepositoryTest extends DatabaseTestCase
{
    private ShipmentRepository $shipments;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shipments = self::getContainer()->get(ShipmentRepository::class);
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testAShipmentSurvivesTheRoundTrip(): void
    {
        $fleet = self::getContainer()->get(FleetRepository::class);
        $driver = $fleet->drivers()[0];
        $vehicle = $fleet->vehicles()[0];
        $shipment = Shipment::create(
            $this->shipments->nextIdentity(),
            $this->shipments->nextReference(),
            Route::between('Málaga', 'Sevilla'),
            Weight::kilograms(321),
            new \DateTimeImmutable('2026-05-04 06:07:08+02:00'),
        );
        $this->shipments->save($shipment);
        $shipment->assign($driver->id(), $vehicle->id(), new \DateTimeImmutable('2026-05-04 07:00:00+02:00'));
        $this->shipments->save($shipment);
        $this->entityManager->clear();

        $loaded = $this->shipments->get($shipment->id());

        self::assertNotSame($shipment, $loaded);
        self::assertSame('FD-0020', $loaded->reference()->value);
        self::assertSame('Málaga', $loaded->route()->origin);
        self::assertSame(321, $loaded->weight()->kilograms);
        self::assertSame(ShipmentStatus::Assigned, $loaded->status());
        self::assertTrue($driver->id()->equals($loaded->driverId() ?? self::fail('no driver')));
        self::assertTrue($vehicle->id()->equals($loaded->vehicleId() ?? self::fail('no vehicle')));
        self::assertSame('2026-05-04T05:00:00+00:00', $loaded->updatedAt()->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame(2, $loaded->version(), 'insert + update');
        self::assertSame([], $loaded->releaseEvents(), 'loading records no events');
    }

    public function testReferencesComeFromASequence(): void
    {
        self::assertSame('FD-0020', $this->shipments->nextReference()->value);
        self::assertSame('FD-0021', $this->shipments->nextReference()->value);
    }

    public function testFiltersAndOrder(): void
    {
        $all = $this->shipments->all();
        self::assertCount(19, $all);
        for ($i = 1, $n = \count($all); $i < $n; ++$i) {
            self::assertGreaterThanOrEqual($all[$i]->updatedAt(), $all[$i - 1]->updatedAt());
        }

        self::assertCount(3, $this->shipments->all(ShipmentStatus::InTransit));

        $fd101 = array_values(array_filter(
            self::getContainer()->get(FleetRepository::class)->vehicles(),
            static fn($vehicle): bool => $vehicle->plate() === 'FD 101',
        ))[0];
        $active = $this->shipments->activeOnVehicle($fd101->id());
        self::assertSame(['Cologne'], array_map(static fn(Shipment $s): string => $s->route()->destination, $active));

        $driver = $active[0]->driverId() ?? self::fail('no driver');
        self::assertCount(1, $this->shipments->activeForDriver($driver));
    }

    public function testAnUnknownIdIsNotFound(): void
    {
        $this->expectException(NotFound::class);

        $this->shipments->get(ShipmentId::fromString('00000000-0000-4000-8000-000000000000'));
    }

    public function testAConcurrentChangeIsDetected(): void
    {
        $shipment = $this->shipments->all(ShipmentStatus::Assigned)[0];
        // Another request changes the same row between our read and our write.
        self::getContainer()->get(Connection::class)->executeStatement(
            'UPDATE shipment SET version = version + 1 WHERE id = ?',
            [$shipment->id()->value],
        );
        $shipment->pickUp(new \DateTimeImmutable());

        $this->expectException(ConcurrentChange::class);
        $this->expectExceptionMessageIsOrContains('was changed by someone else');

        $this->shipments->save($shipment);
    }
}
