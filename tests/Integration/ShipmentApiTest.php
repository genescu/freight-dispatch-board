<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Dispatch\Domain\Event\ShipmentCreated;
use App\Dispatch\Domain\Event\ShipmentStatusChanged;
use App\Tests\Support\Json;
use App\Tests\Support\RecordingEventPublisher;

final class ShipmentApiTest extends DatabaseTestCase
{
    public function testListsTheDemoShipmentsNewestChangeFirst(): void
    {
        $all = $this->call('GET', '/api/shipments');

        self::assertResponseIsSuccessful();
        self::assertSame(19, $all->count());
        self::assertSame(
            ['id', 'reference', 'origin', 'destination', 'weightKg', 'status', 'statusLabel', 'driverName', 'vehiclePlate', 'failureReason', 'updatedAt', 'canAssign', 'canFail', 'nextSteps'],
            $all->at(0)->keys(),
        );
        self::assertSame(2, $this->call('GET', '/api/shipments?status=failed')->count());
        self::assertSame(5, $this->call('GET', '/api/shipments?status=created')->count());
    }

    public function testAnUnknownStatusFilterIsRefused(): void
    {
        $this->client->request('GET', '/api/shipments?status=lost');

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
    }

    public function testCreateReturns201WithLocationAndPublishesTheEvent(): void
    {
        $created = $this->call('POST', '/api/shipments', [
            'origin' => 'Oslo',
            'destination' => 'Malmö',
            'weightKg' => 750,
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('FD-0020', $created->string('reference'));
        self::assertSame('Malmö', $created->string('destination'));
        self::assertSame('created', $created->string('status'));
        self::assertTrue($created->data['canAssign']);
        self::assertResponseHeaderSame('Location', '/api/shipments/' . $created->string('id'));
        self::assertSame($created->data, $this->call('GET', '/api/shipments/' . $created->string('id'))->data);

        $events = $this->events()->published;
        self::assertCount(1, $events);
        self::assertInstanceOf(ShipmentCreated::class, $events[0]);
    }

    public function testInvalidInputIs422WithTheFields(): void
    {
        $problem = $this->call('POST', '/api/shipments', [
            'origin' => 'X',
            'destination' => '',
            'weightKg' => 0,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame('The request body is not valid.', $problem->string('detail'));
        self::assertSame(['origin', 'destination', 'destination', 'weightKg'], $problem->at('violations')->column('field'));
    }

    public function testTheSamePlaceTwiceIs422FromTheDomain(): void
    {
        $problem = $this->call('POST', '/api/shipments', [
            'origin' => 'Lyon',
            'destination' => 'lyon',
            'weightKg' => 10,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Origin and destination must be different places.', $problem->string('detail'));
    }

    public function testTheWholeLifeCycleOverHttp(): void
    {
        $id = $this->call('POST', '/api/shipments', [
            'origin' => 'Oslo',
            'destination' => 'Malmö',
            'weightKg' => 750,
        ])->string('id');
        [$driver, $vehicle] = $this->crewWithRoom(750);

        $assigned = $this->call('POST', \sprintf('/api/shipments/%s/assign', $id), [
            'driverId' => $driver,
            'vehicleId' => $vehicle,
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('assigned', $assigned->string('status'));
        self::assertSame(['pick-up'], $assigned->data['nextSteps']);

        foreach ([
            'pick-up' => 'picked_up',
            'depart' => 'in_transit',
            'deliver' => 'delivered',
        ] as $step => $status) {
            self::assertSame($status, $this->call('POST', \sprintf('/api/shipments/%s/%s', $id, $step))->string('status'));
        }

        $statusChanges = array_filter($this->events()->published, static fn(object $event): bool => $event instanceof ShipmentStatusChanged);
        self::assertCount(4, $statusChanges);
    }

    public function testRuleViolationsAre409(): void
    {
        $id = $this->call('POST', '/api/shipments', [
            'origin' => 'Oslo',
            'destination' => 'Bergen',
            'weightKg' => 39_000,
        ])->string('id');
        [$driver, $vehicle] = $this->crewWithRoom(0);

        $problem = $this->call('POST', \sprintf('/api/shipments/%s/assign', $id), [
            'driverId' => $driver,
            'vehicleId' => $vehicle,
        ]);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('does not fit', $problem->string('detail'));

        $problem = $this->call('POST', \sprintf('/api/shipments/%s/deliver', $id));
        self::assertResponseStatusCodeSame(409);
        self::assertStringEndsWith('cannot move from "Created" to "Delivered".', $problem->string('detail'));

        $problem = $this->call('POST', \sprintf('/api/shipments/%s/fail', $id), [
            'reason' => 'Cancelled',
        ]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('Conflict', $problem->string('title'));
    }

    public function testUnknownIdsAre404(): void
    {
        $problem = $this->call('GET', '/api/shipments/00000000-0000-4000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('Shipment "00000000-0000-4000-8000-000000000000" does not exist.', $problem->string('detail'));
    }

    public function testFailNeedsAReason(): void
    {
        $assigned = $this->call('GET', '/api/shipments?status=assigned')->at(0)->string('id');

        $problem = $this->call('POST', \sprintf('/api/shipments/%s/fail', $assigned), [
            'reason' => '',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['reason'], $problem->at('violations')->column('field'));

        $failed = $this->call('POST', \sprintf('/api/shipments/%s/fail', $assigned), [
            'reason' => 'Gate closed',
        ]);
        self::assertSame('Gate closed', $failed->string('failureReason'));
    }

    public function testFleetEndpoints(): void
    {
        $drivers = $this->call('GET', '/api/drivers');
        $vehicles = $this->call('GET', '/api/vehicles');

        self::assertSame(8, $drivers->count());
        self::assertSame(8, $vehicles->count());
        self::assertSame(['id', 'plate', 'capacityKg', 'loadKg'], $vehicles->at(0)->keys());
        self::assertSame(1_900, $vehicles->at(0)->int('loadKg'), 'FD 101 carries the active Rotterdam–Cologne shipment');
    }

    public function testOpenApiDocumentAndHealth(): void
    {
        $document = $this->call('GET', '/api/doc.json');
        self::assertSame('Freight dispatch API', $document->at('info')->string('title'));
        $paths = array_map(strval(...), $document->at('paths')->keys());
        sort($paths);
        self::assertSame(
            ['/api/drivers', '/api/shipments', '/api/shipments/{id}', '/api/shipments/{id}/assign', '/api/shipments/{id}/fail', '/api/shipments/{id}/{step}', '/api/vehicles'],
            $paths,
        );

        $this->client->request('GET', '/api/doc');
        self::assertResponseIsSuccessful();

        self::assertSame([
            'status' => 'ok',
            'database' => 'up',
        ], $this->call('GET', '/health')->data);
    }

    /**
     * Every demo driver is on the road; a new shipment joins a driver on the vehicle they already drive.
     *
     * @return array{string, string} driver id and vehicle id with at least $kg free
     */
    private function crewWithRoom(int $kg): array
    {
        $vehicles = [];
        foreach ($this->call('GET', '/api/vehicles')->items() as $vehicle) {
            $vehicles[$vehicle->string('plate')] = $vehicle;
        }

        foreach ($this->call('GET', '/api/drivers')->items() as $driver) {
            $plate = $driver->data['onVehicle'] ?? null;
            $vehicle = \is_string($plate) ? ($vehicles[$plate] ?? null) : null;
            if ($vehicle !== null && $vehicle->int('capacityKg') - $vehicle->int('loadKg') >= $kg) {
                return [$driver->string('id'), $vehicle->string('id')];
            }
        }

        self::fail('no crew with room');
    }

    private function events(): RecordingEventPublisher
    {
        return self::getContainer()->get(RecordingEventPublisher::class);
    }

    /**
     * @param array<string, int|string>|null $body
     */
    private function call(string $method, string $uri, ?array $body = null): Json
    {
        $this->client->request(
            $method,
            $uri,
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: $body === null ? null : json_encode($body, \JSON_THROW_ON_ERROR),
        );

        return Json::decode((string) $this->client->getResponse()->getContent());
    }
}
