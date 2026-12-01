<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Убирает дублирующий индекс по `courier_shifts.courier_id`.
 *
 * Ограничение исключения `courier_shifts_no_overlap` опирается на GiST-индекс
 * по тому же столбцу, поэтому отдельный индекс внешнего ключа (созданный
 * автоматически при появлении таблицы) только занимает место и замедляет вставку.
 * Внешний ключ продолжает проверяться по индексу ограничения.
 */
final class Version20261123120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Удаление дублирующего индекса courier_shifts(courier_id): его роль выполняет индекс ограничения исключения';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_be12f5e6e3d8151c');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_be12f5e6e3d8151c ON courier_shifts (courier_id)');
    }
}
