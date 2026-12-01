<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Зоны обслуживания и районы внутри них.
 *
 * Границы лежат в `jsonb` (GeoJSON): проверка попадания точки выполняется
 * в домене, а GIN-индекс оставлен под будущие выборки «какая зона содержит
 * точку» без полного перебора. Уникальность кода без учёта регистра
 * обеспечена хранением в нижнем регистре и CHECK-ограничением.
 */
final class Version20261122114500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Таблицы zones и service_areas для зон обслуживания и районов';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE zones (id UUID NOT NULL, code VARCHAR(32) NOT NULL, name VARCHAR(120) NOT NULL, boundary JSONB NOT NULL, base_fee_amount INT NOT NULL, currency VARCHAR(3) NOT NULL, is_active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_zones_code ON zones (code)');
        $this->addSql('CREATE INDEX idx_zones_boundary_gin ON zones USING gin (boundary jsonb_path_ops)');
        $this->addSql('CREATE INDEX idx_zones_active ON zones (is_active)');
        $this->addSql('ALTER TABLE zones ADD CONSTRAINT chk_zones_code_lower CHECK (code = LOWER(code))');
        $this->addSql('ALTER TABLE zones ADD CONSTRAINT chk_zones_base_fee CHECK (base_fee_amount >= 0)');

        $this->addSql('CREATE TABLE service_areas (id UUID NOT NULL, zone_id UUID NOT NULL, district VARCHAR(120) NOT NULL, boundary JSONB NOT NULL, is_active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_service_areas_zone_district ON service_areas (zone_id, district)');
        $this->addSql('CREATE INDEX idx_service_areas_zone ON service_areas (zone_id)');
        $this->addSql('ALTER TABLE service_areas ADD CONSTRAINT fk_service_areas_zone FOREIGN KEY (zone_id) REFERENCES zones (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql("ALTER TABLE service_areas ADD CONSTRAINT chk_service_areas_district CHECK (BTRIM(district) <> '')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE service_areas DROP CONSTRAINT chk_service_areas_district');
        $this->addSql('ALTER TABLE service_areas DROP CONSTRAINT fk_service_areas_zone');
        $this->addSql('DROP TABLE service_areas');

        $this->addSql('ALTER TABLE zones DROP CONSTRAINT chk_zones_base_fee');
        $this->addSql('ALTER TABLE zones DROP CONSTRAINT chk_zones_code_lower');
        $this->addSql('DROP TABLE zones');
    }
}
