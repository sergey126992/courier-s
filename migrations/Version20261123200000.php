<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Числовые псевдоидентификаторы для сервиса оповещений (`notifier_id`).
 *
 * Контракты событий (`courier/contracts/notifications/*.v1.json`) описывают
 * идентификаторы как целые числа: сервис оповещений разбирает `int64` и держит
 * собственные числовые ключи получателей. Поэтому у пользователей, заказов
 * и назначений появляется стабильный числовой псевдоидентификатор:
 * последовательность выдаёт его при вставке строки, отдельная миграция данных
 * не нужна — PostgreSQL вычисляет `DEFAULT` и для уже существующих строк.
 */
final class Version20261123200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Числовые псевдоидентификаторы notifier_id для пользователей, заказов и назначений.';
    }

    public function up(Schema $schema): void
    {
        // Последовательности отдельные для каждой сущности: значение стабильно
        // и не зависит от порядка вставки строк других таблиц.
        $this->addSql('CREATE SEQUENCE user_notifier_seq START 1 INCREMENT 1');
        $this->addSql('CREATE SEQUENCE order_notifier_seq START 1 INCREMENT 1');
        $this->addSql('CREATE SEQUENCE assignment_notifier_seq START 1 INCREMENT 1');

        $this->addSql("ALTER TABLE users ADD COLUMN notifier_id BIGINT DEFAULT nextval('user_notifier_seq') NOT NULL");
        $this->addSql("ALTER TABLE orders ADD COLUMN notifier_id BIGINT DEFAULT nextval('order_notifier_seq') NOT NULL");
        $this->addSql("ALTER TABLE assignments ADD COLUMN notifier_id BIGINT DEFAULT nextval('assignment_notifier_seq') NOT NULL");

        $this->addSql('CREATE UNIQUE INDEX uniq_users_notifier_id ON users (notifier_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_orders_notifier_id ON orders (notifier_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_assignments_notifier_id ON assignments (notifier_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_assignments_notifier_id');
        $this->addSql('DROP INDEX uniq_orders_notifier_id');
        $this->addSql('DROP INDEX uniq_users_notifier_id');

        $this->addSql('ALTER TABLE assignments DROP COLUMN notifier_id');
        $this->addSql('ALTER TABLE orders DROP COLUMN notifier_id');
        $this->addSql('ALTER TABLE users DROP COLUMN notifier_id');

        $this->addSql('DROP SEQUENCE assignment_notifier_seq');
        $this->addSql('DROP SEQUENCE order_notifier_seq');
        $this->addSql('DROP SEQUENCE user_notifier_seq');
    }
}
