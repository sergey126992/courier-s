<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Индексы отчёта по заказам (пункт 29 плана).
 *
 * Каждый индекс добавлен только после замера: планы «до/после» и выводы
 * лежат в `docs/performance/Отчёт по заказам — планы до и после.md`.
 * Индексы, чья польза не подтвердилась (очередь диспетчера и список
 * отправителя), здесь отсутствуют: их обслуживают индексы пункта 21.
 */
final class Version20261123170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Индексы отчёта по заказам: период создания, отмены, вручения и активные назначения.';
    }

    public function up(Schema $schema): void
    {
        // Период создания: покрывает выборку «созданные за период» целиком.
        $this->addSql('CREATE INDEX orders_requested_covering ON orders (requested_at) INCLUDE (transport_type, price_amount, price_currency, eta_minutes)');

        // Отмены: частичный индекс, потому что интересны только отменённые заказы.
        $this->addSql('CREATE INDEX orders_cancelled_at_covering ON orders (cancelled_at) INCLUDE (price_currency) WHERE cancelled_at IS NOT NULL');

        // Вручения: драйвер выборки «вручённые за период» — время перехода в delivered.
        $this->addSql("CREATE INDEX order_status_history_delivered_covering ON order_status_history (occurred_at) INCLUDE (order_id) WHERE to_status = 'delivered'");

        // Активные назначения: подсчёт курьеров по вручённым заказам без чтения истории.
        $this->addSql("CREATE INDEX assignments_delivered_covering ON assignments (order_id) INCLUDE (courier_id) WHERE status = 'delivered'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX assignments_delivered_covering');
        $this->addSql('DROP INDEX order_status_history_delivered_covering');
        $this->addSql('DROP INDEX orders_cancelled_at_covering');
        $this->addSql('DROP INDEX orders_requested_covering');
    }
}
