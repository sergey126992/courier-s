<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Интеграционный smoke-тест: приложение реально подключается к PostgreSQL
 * и работает с отдельной тестовой базой, а не с базой разработчика.
 */
final class DatabaseConnectionTest extends KernelTestCase
{
    #[Test]
    public function itConnectsToTheTestDatabase(): void
    {
        self::bootKernel();

        $database = $this->entityManager()->getConnection()->fetchOne('SELECT current_database()');

        self::assertSame('courier_s_test', $database);
    }

    #[Test]
    public function itRunsQueryInsideTransactionIsolation(): void
    {
        self::bootKernel();

        $value = $this->entityManager()->getConnection()->fetchOne('SELECT 1');

        self::assertSame(1, (int) $value);
    }

    #[Test]
    public function itRunsWithDamaStaticConnections(): void
    {
        self::bootKernel();

        // dama/doctrine-test-bundle держит статическое соединение и оборачивает
        // каждый тест в транзакцию, которая откатывается после прогона.
        self::assertTrue(StaticDriver::isKeepStaticConnections(), 'DAMA должен быть включён в тестовом окружении.');
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
