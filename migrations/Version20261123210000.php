<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Проекция доставки уведомлений (`notification_deliveries`).
 *
 * Обратные события `notification.sent` / `notification.failed` приходят
 * с числовыми идентификаторами сервиса оповещений. `message_id` — ключ
 * идемпотентности; `order_id` — UUID заказа нашего монолита (NULL, если
 * заказа с таким числовым псевдоидентификатором нет).
 */
final class Version20261123210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Проекция доставки уведомлений: notification_deliveries.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE notification_deliveries (
                message_id UUID NOT NULL,
                notification_id BIGINT NOT NULL,
                order_id UUID DEFAULT NULL,
                recipient_id BIGINT NOT NULL,
                channel VARCHAR(16) NOT NULL,
                status VARCHAR(16) NOT NULL,
                attempt INT NOT NULL,
                error_code VARCHAR(64) DEFAULT NULL,
                occurred_at TIMESTAMP(6) WITH TIME ZONE NOT NULL,
                created_at TIMESTAMP(6) WITH TIME ZONE NOT NULL,
                PRIMARY KEY (message_id)
            )',
        );

        $this->addSql('CREATE INDEX idx_notification_deliveries_order ON notification_deliveries (order_id)');
        $this->addSql('CREATE INDEX idx_notification_deliveries_status ON notification_deliveries (status)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE notification_deliveries');
    }
}
