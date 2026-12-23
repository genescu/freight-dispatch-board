<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223104830 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Shipments, drivers, vehicles and the shipment number sequence';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE driver (name VARCHAR(80) NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE shipment (reference VARCHAR(16) NOT NULL, origin VARCHAR(60) NOT NULL, destination VARCHAR(60) NOT NULL, weight_kg INT NOT NULL, status VARCHAR(16) NOT NULL, driver_id UUID DEFAULT NULL, vehicle_id UUID DEFAULT NULL, failure_reason VARCHAR(200) DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, version INT DEFAULT 1 NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX shipment_status_idx ON shipment (status)');
        $this->addSql('CREATE INDEX shipment_vehicle_idx ON shipment (vehicle_id)');
        $this->addSql('CREATE INDEX shipment_driver_idx ON shipment (driver_id)');
        $this->addSql('CREATE UNIQUE INDEX shipment_reference_uniq ON shipment (reference)');
        $this->addSql('CREATE TABLE vehicle (plate VARCHAR(15) NOT NULL, capacity_kg INT NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX vehicle_plate_uniq ON vehicle (plate)');
        // Shipment numbers (FD-0001 …) come from a sequence: gap-free enough, never duplicated under concurrency.
        $this->addSql('CREATE SEQUENCE shipment_reference_seq START 1');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP SEQUENCE shipment_reference_seq');
        $this->addSql('DROP TABLE vehicle');
        $this->addSql('DROP TABLE shipment');
        $this->addSql('DROP TABLE driver');
    }
}
