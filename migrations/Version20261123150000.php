<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Журнал исходящих событий (Outbox) и журнал обработанных входящих (Inbox).
 *
 * Outbox пишется в той же транзакции, что и бизнес-изменение, поэтому событие
 * не теряется при сбое. Inbox хранит идентификаторы обработанных сообщений:
 * повторная доставка не создаёт второго эффекта.
 */
final class Version20261123150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Журналы Outbox (outbox_messages) и Inbox (inbox_messages)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE outbox_messages (id UUID NOT NULL, event_type VARCHAR(64) NOT NULL, event_version INT NOT NULL, payload JSONB NOT NULL, correlation_id VARCHAR(128) DEFAULT NULL, occurred_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, available_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, published_at TIMESTAMP(6) WITH TIME ZONE DEFAULT NULL, attempts INT DEFAULT 0 NOT NULL, last_error VARCHAR(64) DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_outbox_pending ON outbox_messages (published_at, available_at)');
        $this->addSql('CREATE INDEX idx_outbox_occurred ON outbox_messages (occurred_at)');

        $this->addSql('CREATE TABLE inbox_messages (message_id VARCHAR(128) NOT NULL, processed_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, PRIMARY KEY (message_id))');
        $this->addSql('CREATE INDEX idx_inbox_processed ON inbox_messages (processed_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inbox_messages');
        $this->addSql('DROP TABLE outbox_messages');
    }
}
