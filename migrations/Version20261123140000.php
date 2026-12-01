<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Трекинг: лента геоточек и последние позиции (FR-TRK-101…116).
 *
 * `tracking_points` — только для добавления: запрет изменения и удаления держит
 * триггер, поэтому «переписать» историю нельзя даже прямым SQL. BRIN по
 * времени рассчитан на растущую ленту, обычные индексы отдают последнюю точку
 * и ленту назначения. `assignment_positions` хранит одну строку на назначение:
 * позиция обновляется вставкой с заменой, число строк не растёт.
 */
final class Version20261123140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Таблицы трекинга: tracking_points (append-only, BRIN по времени) и assignment_positions';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE assignment_positions (id UUID NOT NULL, latitude NUMERIC(9, 6) NOT NULL, longitude NUMERIC(9, 6) NOT NULL, recorded_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, assignment_id UUID NOT NULL, order_id UUID NOT NULL, courier_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_assignment_positions_order ON assignment_positions (order_id)');
        $this->addSql('CREATE INDEX idx_assignment_positions_courier ON assignment_positions (courier_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_assignment_positions_assignment ON assignment_positions (assignment_id)');
        $this->addSql('CREATE TABLE tracking_points (id UUID NOT NULL, latitude NUMERIC(9, 6) NOT NULL, longitude NUMERIC(9, 6) NOT NULL, source VARCHAR(16) NOT NULL, recorded_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, assignment_id UUID NOT NULL, order_id UUID NOT NULL, courier_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_tracking_points_assignment_recorded ON tracking_points (assignment_id, recorded_at)');
        $this->addSql('CREATE INDEX idx_tracking_points_recorded_brin ON tracking_points USING brin (recorded_at)');
        $this->addSql('CREATE INDEX idx_tracking_points_order_recorded ON tracking_points (order_id, recorded_at)');
        $this->addSql('CREATE INDEX IDX_8F360D65D19302F8 ON tracking_points (assignment_id)');
        $this->addSql('CREATE INDEX IDX_8F360D658D9F6D38 ON tracking_points (order_id)');
        $this->addSql('CREATE INDEX IDX_8F360D65E3D8151C ON tracking_points (courier_id)');
        $this->addSql('ALTER TABLE assignment_positions ADD CONSTRAINT FK_1B8CE19BD19302F8 FOREIGN KEY (assignment_id) REFERENCES assignments (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignment_positions ADD CONSTRAINT FK_1B8CE19B8D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignment_positions ADD CONSTRAINT FK_1B8CE19BE3D8151C FOREIGN KEY (courier_id) REFERENCES users (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE tracking_points ADD CONSTRAINT FK_8F360D65D19302F8 FOREIGN KEY (assignment_id) REFERENCES assignments (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE tracking_points ADD CONSTRAINT FK_8F360D658D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE tracking_points ADD CONSTRAINT FK_8F360D65E3D8151C FOREIGN KEY (courier_id) REFERENCES users (id) ON DELETE RESTRICT NOT DEFERRABLE');

        // Лента геоточек только дополняется: запрет на уровне схемы (FR-TRK-102).
        $this->addSql(<<<'SQL'
                CREATE FUNCTION tracking_points_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'tracking_points append-only: % is forbidden', TG_OP;
                END;
                $$
            SQL);
        $this->addSql('CREATE TRIGGER trg_tracking_points_append_only BEFORE UPDATE OR DELETE ON tracking_points FOR EACH ROW EXECUTE FUNCTION tracking_points_append_only()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TRIGGER trg_tracking_points_append_only ON tracking_points');
        $this->addSql('DROP FUNCTION tracking_points_append_only()');
        $this->addSql('ALTER TABLE assignment_positions DROP CONSTRAINT FK_1B8CE19BD19302F8');
        $this->addSql('ALTER TABLE assignment_positions DROP CONSTRAINT FK_1B8CE19B8D9F6D38');
        $this->addSql('ALTER TABLE assignment_positions DROP CONSTRAINT FK_1B8CE19BE3D8151C');
        $this->addSql('ALTER TABLE tracking_points DROP CONSTRAINT FK_8F360D65D19302F8');
        $this->addSql('ALTER TABLE tracking_points DROP CONSTRAINT FK_8F360D658D9F6D38');
        $this->addSql('ALTER TABLE tracking_points DROP CONSTRAINT FK_8F360D65E3D8151C');
        $this->addSql('DROP TABLE assignment_positions');
        $this->addSql('DROP TABLE tracking_points');
    }
}
