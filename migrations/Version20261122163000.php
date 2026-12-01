<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ключи идемпотентности создания заказа.
 *
 * Пара `(user_id, key)` уникальна: ключ скоупится пользователем, поэтому разные
 * отправители не конфликтуют. Сохраняется хеш запроса и готовый ответ — повтор
 * возвращает тот же результат, а другое тело запроса даёт конфликт.
 * Срок жизни ограничен; очистку истёкших записей делает планировщик (пункт 27).
 */
final class Version20261122163000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Таблица idempotency_keys для идемпотентного создания заказа';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE idempotency_keys (id UUID NOT NULL, key VARCHAR(64) NOT NULL, request_hash VARCHAR(64) NOT NULL, state VARCHAR(16) NOT NULL, response_code INT DEFAULT NULL, response_body TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_idempotency_user_key ON idempotency_keys (user_id, key)');
        $this->addSql('CREATE INDEX idx_idempotency_expires ON idempotency_keys (expires_at)');
        $this->addSql('ALTER TABLE idempotency_keys ADD CONSTRAINT fk_idempotency_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql("ALTER TABLE idempotency_keys ADD CONSTRAINT chk_idempotency_state CHECK (state IN ('in_progress', 'completed'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE idempotency_keys DROP CONSTRAINT chk_idempotency_state');
        $this->addSql('ALTER TABLE idempotency_keys DROP CONSTRAINT fk_idempotency_user');
        $this->addSql('DROP TABLE idempotency_keys');
    }
}
