<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Особые правила PostgreSQL, которые не выражаются маппингом Doctrine.
 *
 * 1. Один активный заказ на курьера — частичный уникальный индекс
 *    (`assignments_one_active_per_courier`): уникальность только по строкам
 *    со статусами assigned/accepted/picked_up (FR-DSP-134).
 * 2. Смены курьера не пересекаются — ограничение исключения
 *    (`courier_shifts_no_overlap`) на диапазонах `tstzrange` (FR-DSP-103).
 * 3. Покрывающий индекс очереди диспетчера (`orders_queue_covering`)
 *    и keyset-индекс списка отправителя (`orders_sender_keyset`).
 *
 * Те же объекты объявлены в App\...\Schema\ManualSchemaIndexesListener, чтобы
 * `doctrine:schema:validate` и `doctrine:migrations:diff` не предлагали их удалить.
 */
final class Version20261123110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Особые правила PostgreSQL: частичный уникальный индекс, ограничение пересечения смен, покрывающий и keyset-индексы';
    }

    public function up(Schema $schema): void
    {
        // Расширение нужно для `EXCLUDE` по равенству идентификатора вместе с диапазоном.
        $this->addSql('CREATE EXTENSION IF NOT EXISTS btree_gist');

        // Один активный заказ на курьера: частичная уникальность по courier_id.
        $this->addSql("CREATE UNIQUE INDEX assignments_one_active_per_courier ON assignments (courier_id) WHERE status IN ('assigned', 'accepted', 'picked_up')");

        // Смены курьера не пересекаются: диапазон полуоткрытый, открытая смена
        // имеет бесконечную верхнюю границу.
        $this->addSql("ALTER TABLE courier_shifts ADD CONSTRAINT courier_shifts_no_overlap EXCLUDE USING gist (courier_id WITH =, tstzrange(started_at, ended_at, '[)') WITH &&)");

        // Очередь диспетчера: выборка по статусу с сортировкой по времени
        // отдаётся из индекса, включая транспорт и сумму.
        $this->addSql('CREATE INDEX orders_queue_covering ON orders (status, created_at) INCLUDE (transport_type, price_amount)');

        // Keyset-пагинация списка отправителя: без OFFSET и сортировки в памяти.
        $this->addSql('CREATE INDEX orders_sender_keyset ON orders (sender_id, created_at DESC, id DESC)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX orders_sender_keyset');
        $this->addSql('DROP INDEX orders_queue_covering');
        $this->addSql('ALTER TABLE courier_shifts DROP CONSTRAINT courier_shifts_no_overlap');
        $this->addSql('DROP INDEX assignments_one_active_per_courier');
        // Расширение не удаляется: оно может использоваться другими объектами базы.
    }
}
