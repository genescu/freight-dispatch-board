<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Dispatch\Domain\Exception\CapacityExceeded;
use App\Dispatch\Domain\Exception\CrewConflict;
use App\Dispatch\Domain\Fleet\Driver;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\Vehicle;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Policy\AssignmentPolicy;
use App\Dispatch\Domain\Shipment\Weight;
use App\Tests\Support\Ids;
use App\Tests\Support\ShipmentMother;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class AssignmentPolicyTest extends TestCase
{
    private AssignmentPolicy $policy;

    private Driver $driver;

    private Vehicle $van;

    protected function setUp(): void
    {
        $this->policy = new AssignmentPolicy();
        $this->driver = new Driver(DriverId::fromString(Ids::uuid(1, 'a000')), 'Ana Petrescu');
        $this->van = new Vehicle(VehicleId::fromString(Ids::uuid(1, 'b000')), 'FD 101', Weight::kilograms(3_500));
    }

    #[DoesNotPerformAssertions]
    public function testALoadThatFitsExactlyIsAccepted(): void
    {
        $this->policy->check(
            ShipmentMother::created(3, 1_500),
            $this->driver,
            $this->van,
            [ShipmentMother::assigned(1, 1_200, 1, 1), ShipmentMother::assigned(2, 800, 1, 1)],
            [ShipmentMother::assigned(1, 1_200, 1, 1), ShipmentMother::assigned(2, 800, 1, 1)],
        );
    }

    public function testOneKiloTooMuchIsRefused(): void
    {
        $this->expectException(CapacityExceeded::class);
        $this->expectExceptionMessageIsOrContains('Vehicle FD 101 carries 2000 kg of 3500 kg; 1501 kg more does not fit.');

        $this->policy->check(
            ShipmentMother::created(3, 1_501),
            $this->driver,
            $this->van,
            [ShipmentMother::assigned(1, 1_200, 1, 1), ShipmentMother::assigned(2, 800, 1, 1)],
            [],
        );
    }

    public function testASingleShipmentHeavierThanTheVehicleIsRefused(): void
    {
        $this->expectException(CapacityExceeded::class);

        $this->policy->check(ShipmentMother::created(3, 3_501), $this->driver, $this->van, [], []);
    }

    public function testADriverOnAnotherVehicleIsRefused(): void
    {
        $this->expectException(CrewConflict::class);
        $this->expectExceptionMessageIsOrContains('Driver Ana Petrescu is already on the road with vehicle FD 202.');

        $this->policy->check(
            ShipmentMother::created(3, 100),
            $this->driver,
            $this->van,
            [],
            [ShipmentMother::assigned(1, 100, 1, 2)],
            [
                Ids::uuid(2, 'b000') => 'FD 202',
            ],
        );
    }

    public function testAVehicleWithAnotherDriverIsRefused(): void
    {
        $this->expectException(CrewConflict::class);
        $this->expectExceptionMessageIsOrContains('Vehicle FD 101 is already driven by Radu Marin.');

        $this->policy->check(
            ShipmentMother::created(3, 100),
            $this->driver,
            $this->van,
            [ShipmentMother::assigned(1, 100, 2, 1)],
            [],
            [],
            [
                Ids::uuid(2, 'a000') => 'Radu Marin',
            ],
        );
    }

    public function testMessagesFallBackToIdsWithoutLookups(): void
    {
        try {
            $this->policy->check(ShipmentMother::created(3, 100), $this->driver, $this->van, [], [ShipmentMother::assigned(1, 100, 1, 2)]);
            self::fail('expected a crew conflict');
        } catch (CrewConflict $conflict) {
            self::assertStringContainsString(Ids::uuid(2, 'b000'), $conflict->getMessage());
        }

        try {
            $this->policy->check(ShipmentMother::created(3, 100), $this->driver, $this->van, [ShipmentMother::assigned(1, 100, 2, 1)], []);
            self::fail('expected a crew conflict');
        } catch (CrewConflict $conflict) {
            self::assertStringContainsString(Ids::uuid(2, 'a000'), $conflict->getMessage());
        }
    }
}
