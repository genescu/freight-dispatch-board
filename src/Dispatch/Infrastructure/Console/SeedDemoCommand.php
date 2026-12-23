<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Console;

use App\Dispatch\Application\Port\FleetRepository;
use App\Dispatch\Application\Port\ShipmentRepository;
use App\Dispatch\Domain\Fleet\Driver;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\Vehicle;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\Route;
use App\Dispatch\Domain\Shipment\Shipment;
use App\Dispatch\Domain\Shipment\Weight;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

/**
 * Fills an empty database with a believable working day. Names and plates are invented; the cities are real
 * places on European freight corridors. Does nothing when drivers already exist, so it is safe on every start.
 */
#[AsCommand(name: 'app:seed-demo', description: 'Load the demo fleet and shipments into an empty database')]
final readonly class SeedDemoCommand
{
    private const array DRIVERS = [
        'Ana Petrescu', 'Radu Marin', 'Lena Vogt', 'Tomás Rivera', 'Ingrid Dahl', 'Mihai Stan', 'Chiara Conti', 'Jonas Weber',
    ];

    /**
     * plate => capacity in kg
     */
    private const array VEHICLES = [
        'FD 101' => 3_500,
        'FD 102' => 3_500,
        'FD 210' => 7_500,
        'FD 220' => 7_500,
        'FD 330' => 12_000,
        'FD 340' => 18_000,
        'FD 450' => 24_000,
        'FD 460' => 24_000,
    ];

    /**
     * origin, destination, kg, final step (0 created … 4 delivered, -1 failed), driver index, vehicle plate, reason
     *
     * @var list<array{string, string, int, int, int, string, string}>
     */
    private const array SHIPMENTS = [
        ['Rotterdam', 'Milan', 1_200, 0, 0, '', ''],
        ['Hamburg', 'Prague', 860, 0, 0, '', ''],
        ['Lyon', 'Barcelona', 2_400, 0, 0, '', ''],
        ['Antwerp', 'Munich', 5_300, 0, 0, '', ''],
        ['Gdańsk', 'Vienna', 640, 0, 0, '', ''],
        ['Rotterdam', 'Cologne', 1_900, 1, 0, 'FD 101', ''],
        ['Basel', 'Turin', 4_100, 1, 2, 'FD 210', ''],
        ['Bremen', 'Copenhagen', 9_800, 1, 4, 'FD 330', ''],
        ['Valencia', 'Marseille', 7_200, 2, 3, 'FD 220', ''],
        ['Le Havre', 'Paris', 15_000, 2, 5, 'FD 340', ''],
        ['Constanța', 'Bucharest', 21_000, 3, 6, 'FD 450', ''],
        ['Trieste', 'Budapest', 3_100, 3, 1, 'FD 102', ''],
        ['Genoa', 'Zurich', 11_500, 3, 7, 'FD 460', ''],
        ['Duisburg', 'Lyon', 6_800, 4, 3, 'FD 220', ''],
        ['Wrocław', 'Leipzig', 2_200, 4, 1, 'FD 102', ''],
        ['Ghent', 'Lille', 900, 4, 0, 'FD 101', ''],
        ['Madrid', 'Porto', 13_400, 4, 5, 'FD 340', ''],
        ['Bilbao', 'Bordeaux', 3_300, -1, 2, 'FD 210', 'Consignee closed, no unloading slot'],
        ['Linz', 'Ljubljana', 8_700, -1, 4, 'FD 330', 'Road closed after a landslide'],
    ];

    public function __construct(
        private FleetRepository $fleet,
        private ShipmentRepository $shipments,
        private ClockInterface $clock,
    ) {}

    public function __invoke(SymfonyStyle $io): int
    {
        if ($this->fleet->drivers() !== []) {
            $io->note('Demo data already present — nothing loaded.');

            return Command::SUCCESS;
        }

        $drivers = [];
        foreach (self::DRIVERS as $name) {
            $driver = new Driver(DriverId::fromString(Uuid::v7()->toRfc4122()), $name);
            $this->fleet->addDriver($driver);
            $drivers[] = $driver;
        }

        $vehicles = [];
        foreach (self::VEHICLES as $plate => $capacity) {
            $vehicle = new Vehicle(VehicleId::fromString(Uuid::v7()->toRfc4122()), $plate, Weight::kilograms($capacity));
            $this->fleet->addVehicle($vehicle);
            $vehicles[$plate] = $vehicle;
        }

        $now = $this->clock->now();
        $count = \count(self::SHIPMENTS);
        foreach (self::SHIPMENTS as $index => [$origin, $destination, $kg, $step, $driver, $plate, $reason]) {
            // Spread the history over the last hours so the board sorts like a real day.
            $at = $now->modify(\sprintf('-%d minutes', ($count - $index) * 17));
            $shipment = Shipment::create(
                $this->shipments->nextIdentity(),
                $this->shipments->nextReference(),
                Route::between($origin, $destination),
                Weight::kilograms($kg),
                $at,
            );
            $this->walk($shipment, $step, $drivers[$driver], $vehicles[$plate] ?? null, $reason, $at);
            $shipment->releaseEvents();
            $this->shipments->save($shipment);
        }

        $io->success(\sprintf('Loaded %d drivers, %d vehicles, %d shipments.', \count($drivers), \count($vehicles), $count));

        return Command::SUCCESS;
    }

    private function walk(Shipment $shipment, int $step, Driver $driver, ?Vehicle $vehicle, string $reason, \DateTimeImmutable $at): void
    {
        if (! $vehicle instanceof Vehicle) {
            return;
        }

        $shipment->assign($driver->id(), $vehicle->id(), $at->modify('+2 minutes'));
        if ($step === -1) {
            $shipment->fail($reason, $at->modify('+9 minutes'));

            return;
        }

        $moves = [
            2 => static fn(Shipment $s) => $s->pickUp($at->modify('+4 minutes')),
            3 => static fn(Shipment $s) => $s->depart($at->modify('+6 minutes')),
            4 => static fn(Shipment $s) => $s->deliver($at->modify('+8 minutes')),
        ];
        foreach ($moves as $reached => $move) {
            if ($step >= $reached) {
                $move($shipment);
            }
        }
    }
}
