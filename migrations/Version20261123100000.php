<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Диспетчеризация: профили курьеров, смены, строки назначений и последние позиции.
 *
 * Проверка непересечения смен и уникальности активного назначения на уровне
 * базы перенесена в пункт 21 (EXCLUDE и partial unique index): там появятся
 * кастомные объекты, которые пока ломают сравнение схемы. В этом пункте
 * ограничения проверяет домен, а здесь — только индексы под запросы подбора.
 */
final class Version20261123100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Таблицы диспетчеризации: courier_profiles, courier_shifts, assignments, courier_last_positions';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE assignments (id UUID NOT NULL, status VARCHAR(16) NOT NULL, strategy VARCHAR(32) NOT NULL, distance_to_pickup_km NUMERIC(8, 3) DEFAULT NULL, assigned_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, order_id UUID NOT NULL, courier_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_assignments_order_status ON assignments (order_id, status)');
        $this->addSql('CREATE INDEX idx_assignments_courier_status ON assignments (courier_id, status)');
        $this->addSql('CREATE INDEX idx_assignments_assigned ON assignments (assigned_at)');
        $this->addSql('CREATE INDEX IDX_308A50DD8D9F6D38 ON assignments (order_id)');
        $this->addSql('CREATE INDEX IDX_308A50DDE3D8151C ON assignments (courier_id)');
        $this->addSql('CREATE TABLE courier_last_positions (id UUID NOT NULL, latitude NUMERIC(9, 6) NOT NULL, longitude NUMERIC(9, 6) NOT NULL, recorded_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, courier_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_courier_last_positions_courier ON courier_last_positions (courier_id)');
        $this->addSql('CREATE TABLE courier_profiles (id UUID NOT NULL, transport_type VARCHAR(20) NOT NULL, light_transport_kind VARCHAR(20) DEFAULT NULL, is_active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_courier_profiles_transport ON courier_profiles (transport_type, is_active)');
        $this->addSql('CREATE UNIQUE INDEX uniq_courier_profiles_user ON courier_profiles (user_id)');
        $this->addSql('CREATE TABLE courier_shifts (id UUID NOT NULL, started_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, ended_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, courier_id UUID NOT NULL, zone_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_courier_shifts_courier_ended ON courier_shifts (courier_id, ended_at)');
        $this->addSql('CREATE INDEX idx_courier_shifts_started ON courier_shifts (started_at)');
        $this->addSql('CREATE INDEX IDX_BE12F5E6E3D8151C ON courier_shifts (courier_id)');
        $this->addSql('CREATE INDEX IDX_BE12F5E69F2C3FAB ON courier_shifts (zone_id)');
        $this->addSql('ALTER TABLE assignments ADD CONSTRAINT FK_308A50DD8D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignments ADD CONSTRAINT FK_308A50DDE3D8151C FOREIGN KEY (courier_id) REFERENCES users (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE courier_last_positions ADD CONSTRAINT FK_1E31FF14E3D8151C FOREIGN KEY (courier_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE courier_profiles ADD CONSTRAINT FK_7BDD0D01A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE courier_shifts ADD CONSTRAINT FK_BE12F5E6E3D8151C FOREIGN KEY (courier_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE courier_shifts ADD CONSTRAINT FK_BE12F5E69F2C3FAB FOREIGN KEY (zone_id) REFERENCES zones (id) ON DELETE RESTRICT NOT DEFERRABLE');
        // Статусы попытки назначения — значения AssignmentStatus.
        $this->addSql("ALTER TABLE assignments ADD CONSTRAINT chk_assignments_status CHECK (status IN ('assigned', 'accepted', 'picked_up', 'delivered', 'failed', 'cancelled'))");
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE assignments DROP CONSTRAINT chk_assignments_status');
        $this->addSql('ALTER TABLE assignments DROP CONSTRAINT FK_308A50DD8D9F6D38');
        $this->addSql('ALTER TABLE assignments DROP CONSTRAINT FK_308A50DDE3D8151C');
        $this->addSql('ALTER TABLE courier_last_positions DROP CONSTRAINT FK_1E31FF14E3D8151C');
        $this->addSql('ALTER TABLE courier_profiles DROP CONSTRAINT FK_7BDD0D01A76ED395');
        $this->addSql('ALTER TABLE courier_shifts DROP CONSTRAINT FK_BE12F5E6E3D8151C');
        $this->addSql('ALTER TABLE courier_shifts DROP CONSTRAINT FK_BE12F5E69F2C3FAB');
        $this->addSql('DROP TABLE assignments');
        $this->addSql('DROP TABLE courier_last_positions');
        $this->addSql('DROP TABLE courier_profiles');
        $this->addSql('DROP TABLE courier_shifts');
    }
}
