<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Persistence\Doctrine;

use App\Dispatch\Application\Port\ConcurrentChange;
use App\Dispatch\Application\Port\ShipmentRepository;
use App\Dispatch\Domain\Exception\NotFound;
use App\Dispatch\Domain\Fleet\DriverId;
use App\Dispatch\Domain\Fleet\VehicleId;
use App\Dispatch\Domain\Shipment\Shipment;
use App\Dispatch\Domain\Shipment\ShipmentId;
use App\Dispatch\Domain\Shipment\ShipmentReference;
use App\Dispatch\Domain\Shipment\ShipmentStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineShipmentRepository implements ShipmentRepository
{
    /**
     * PostgreSQL sequence created by the first migration.
     */
    private const string REFERENCE_SEQUENCE = 'shipment_reference_seq';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    public function nextIdentity(): ShipmentId
    {
        return ShipmentId::fromString(Uuid::v7()->toRfc4122());
    }

    public function nextReference(): ShipmentReference
    {
        $next = $this->entityManager->getConnection()->fetchOne(
            \sprintf("SELECT nextval('%s')", self::REFERENCE_SEQUENCE),
        );

        if (! is_numeric($next)) {
            throw new \UnexpectedValueException(\sprintf('Sequence %s returned no number.', self::REFERENCE_SEQUENCE));
        }

        return ShipmentReference::fromSequence((int) $next);
    }

    public function get(ShipmentId $id): Shipment
    {
        return $this->entityManager->find(Shipment::class, $id->value)
            ?? throw NotFound::of('Shipment', $id->value);
    }

    public function save(Shipment $shipment): void
    {
        try {
            $this->entityManager->persist($shipment);
            $this->entityManager->flush();
        } catch (OptimisticLockException $exception) {
            throw new ConcurrentChange(
                \sprintf('Shipment %s was changed by someone else; reload and try again.', $shipment->reference()),
                0,
                $exception,
            );
        }
    }

    public function all(?ShipmentStatus $status = null): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Shipment::class, 's')
            ->orderBy('s.updatedAt', \SortDirection::Descending)
            ->addOrderBy('s.reference', \SortDirection::Descending);
        if ($status instanceof ShipmentStatus) {
            $query->where('s.status = :status')->setParameter('status', $status);
        }

        /** @var list<Shipment> */
        return $query->getQuery()->getResult();
    }

    public function activeOnVehicle(VehicleId $vehicle): array
    {
        return $this->active('vehicleId', $vehicle->value);
    }

    public function activeForDriver(DriverId $driver): array
    {
        return $this->active('driverId', $driver->value);
    }

    /**
     * @return list<Shipment>
     */
    private function active(string $field, string $id): array
    {
        /** @var list<Shipment> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Shipment::class, 's')
            ->where(\sprintf('s.%s = :id', $field))
            ->andWhere('s.status IN (:active)')
            ->setParameter('id', $id)
            ->setParameter('active', array_map(
                static fn(ShipmentStatus $status): string => $status->value,
                array_values(array_filter(ShipmentStatus::cases(), static fn(ShipmentStatus $s): bool => $s->isActive())),
            ))
            ->getQuery()
            ->getResult();
    }
}
