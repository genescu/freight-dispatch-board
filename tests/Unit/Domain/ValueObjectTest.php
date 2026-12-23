<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Dispatch\Domain\Exception\InvalidValue;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\Route;
use App\Dispatch\Domain\Shipment\ShipmentReference;
use App\Dispatch\Domain\Shipment\Weight;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ValueObjectTest extends TestCase
{
    public function testIdsAreNormalizedAndCompareByTypeAndValue(): void
    {
        $id = DriverId::fromString(' 0A1B2C3D-0000-4000-8000-000000000001 ');

        self::assertSame('0a1b2c3d-0000-4000-8000-000000000001', $id->value);
        self::assertSame($id->value, (string) $id);
        self::assertTrue($id->equals(DriverId::fromString('0a1b2c3d-0000-4000-8000-000000000001')));
        self::assertFalse($id->equals(DriverId::fromString('0a1b2c3d-0000-4000-8000-000000000002')));
        self::assertFalse($id->equals(VehicleId::fromString('0a1b2c3d-0000-4000-8000-000000000001')));
    }

    #[TestWith([''])]
    #[TestWith(['not-a-uuid'])]
    #[TestWith(['0a1b2c3d-0000-4000-8000-00000000000'])]
    #[TestWith(['x0a1b2c3d-0000-4000-8000-000000000001'])]
    #[TestWith(['0a1b2c3d-0000-4000-8000-000000000001x'])]
    #[TestWith(['0a1b2c3g-0000-4000-8000-000000000001'])]
    public function testInvalidIdsAreRefused(string $value): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('is not a valid id');

        DriverId::fromString($value);
    }

    #[TestWith([1])]
    #[TestWith([40_000])]
    public function testWeightAcceptsTheRange(int $kg): void
    {
        self::assertSame($kg, Weight::kilograms($kg)->kilograms);
    }

    #[TestWith([0])]
    #[TestWith([40_001])]
    #[TestWith([-5])]
    public function testWeightRefusesOutsideTheRange(int $kg): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('Weight must be between 1 and 40000 kg, got %d.', $kg));

        Weight::kilograms($kg);
    }

    public function testRouteIsTrimmed(): void
    {
        $route = Route::between('  Lyon ', ' Turin  ');

        self::assertSame('Lyon', $route->origin);
        self::assertSame('Turin', $route->destination);
    }

    public function testRouteAcceptsLengthLimits(): void
    {
        $route = Route::between('Ab', str_repeat('x', 60));

        self::assertSame('Ab', $route->origin);
        self::assertSame(60, mb_strlen($route->destination));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function badRoutes(): iterable
    {
        yield 'origin too short' => ['A', 'Turin', 'Origin must be 2 to 60 characters long.'];
        yield 'destination too long' => ['Lyon', str_repeat('y', 61), 'Destination must be 2 to 60 characters long.'];
        yield 'blank origin' => ['   ', 'Turin', 'Origin must be 2 to 60 characters long.'];
        yield 'same place' => ['Lyon', 'LYON', 'Origin and destination must be different places.'];
        yield 'same place, accents' => ['Málaga', 'MÁLAGA', 'Origin and destination must be different places.'];
        yield 'same place, accents first' => ['ÉVORA', 'évora', 'Origin and destination must be different places.'];
    }

    #[DataProvider('badRoutes')]
    public function testRouteRefusesBadPlaces(string $origin, string $destination, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        Route::between($origin, $destination);
    }

    public function testRouteCountsCharactersNotBytes(): void
    {
        self::assertSame('Łódź', Route::between('Łódź', 'Kraków')->origin);
        self::assertSame('Åå', Route::between('Åå', 'Oslo')->origin);
        self::assertSame(60, mb_strlen(Route::between(str_repeat('ä', 60), 'Oslo')->origin));
        self::assertSame(60, mb_strlen(Route::between('Oslo', str_repeat('ö', 60))->destination));
    }

    public function testReferenceFromSequence(): void
    {
        self::assertSame('FD-0001', ShipmentReference::fromSequence(1)->value);
        self::assertSame('FD-12345', (string) ShipmentReference::fromSequence(12345));
        self::assertSame('FD-0042', ShipmentReference::fromString('FD-0042')->value);
    }

    public function testReferenceRefusesZero(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A shipment number starts at 1.');

        ShipmentReference::fromSequence(0);
    }

    #[TestWith(['FD-042'])]
    #[TestWith(['XFD-0042'])]
    #[TestWith(['FD-0042x'])]
    public function testReferenceRefusesOtherFormats(string $value): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('is not a shipment reference');

        ShipmentReference::fromString($value);
    }
}
