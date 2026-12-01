<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Пользователи и профили отправителей.
 *
 * Регистронезависимая уникальность email обеспечена двумя шагами:
 * приложение всегда хранит адрес в нижнем регистре, а CHECK-ограничение
 * не даёт записать иное представление в обход приложения.
 */
final class Version20261122045941 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Таблицы users и sender_profiles для входа и профиля отправителя';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE users (id UUID NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, name VARCHAR(120) NOT NULL, role VARCHAR(20) NOT NULL, email_verified_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, token_version INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_users_email ON users (email)');
        $this->addSql('ALTER TABLE users ADD CONSTRAINT chk_users_email_lower CHECK (email = LOWER(email))');
        $this->addSql("ALTER TABLE users ADD CONSTRAINT chk_users_role CHECK (role IN ('sender', 'courier', 'dispatcher', 'admin'))");

        $this->addSql('CREATE TABLE sender_profiles (id UUID NOT NULL, phone VARCHAR(32) DEFAULT NULL, company VARCHAR(160) DEFAULT NULL, default_address JSON DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_sender_profiles_user ON sender_profiles (user_id)');
        $this->addSql('ALTER TABLE sender_profiles ADD CONSTRAINT fk_sender_profiles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sender_profiles DROP CONSTRAINT fk_sender_profiles_user');
        $this->addSql('DROP TABLE sender_profiles');
        $this->addSql('ALTER TABLE users DROP CONSTRAINT chk_users_role');
        $this->addSql('ALTER TABLE users DROP CONSTRAINT chk_users_email_lower');
        $this->addSql('DROP TABLE users');
    }
}
