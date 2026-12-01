<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\Outbox\Port\ContractChecker;
use App\DependencyInjection\Configuration;
use App\Domain\Order\Event\OrderCreated;
use App\Domain\Order\OrderStatus;
use App\Infrastructure\Notifications\EventPayloadFactory;
use App\Infrastructure\Notifications\Schema\EventSchemaValidator;
use App\Infrastructure\Outbox\MappedEventNameResolver;
use App\Tests\Support\Notifications\FixedNotifierIdentifiers;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Uid\Uuid;

/**
 * Контрактный уровень: приложение берёт каталог схем из конфигурации/окружения.
 *
 * Валидатор — единственная реализация порта `ContractChecker`, а его каталог приходит
 * из `courier.notifications.contracts_path` (env `NOTIFICATIONS_CONTRACTS_PATH`), а не из кода.
 */
final class EventContractWiringTest extends KernelTestCase
{
    #[Test]
    public function contractCheckerIsTheSchemaValidatorWiredToTheMountedCatalog(): void
    {
        self::bootKernel();

        $checker = self::getContainer()->get(ContractChecker::class);

        self::assertInstanceOf(EventSchemaValidator::class, $checker);

        $event = new OrderCreated(
            Uuid::v7()->toRfc4122(),
            'ORD-20261123-0100',
            'TRK-0100',
            Uuid::v7()->toRfc4122(),
            OrderStatus::Created,
            new \DateTimeImmutable('2026-11-23T12:00:00+03:00'),
        );
        $envelope = (new EventPayloadFactory('ru', new FixedNotifierIdentifiers()))->build(
            $event,
            (new MappedEventNameResolver())->resolve($event),
            Uuid::v7()->toRfc4122(),
            null,
            new \DateTimeImmutable('2026-11-23T12:00:00+03:00'),
        )['envelope'];

        self::assertNull(
            $checker->check('order.created', $envelope),
            'Валидатор читает схемы по пути из конфигурации и принимает настоящий конверт.',
        );
    }

    #[Test]
    public function catalogPathComesFromEnvironmentAndHasMountedDefault(): void
    {
        self::bootKernel();

        /** @var array{notifications: array{contracts_path: string}} $config */
        $config = (new Processor())->processConfiguration(new Configuration(), []);
        self::assertSame('/app/contracts/notifications', $config['notifications']['contracts_path']);

        $path = $_SERVER['NOTIFICATIONS_CONTRACTS_PATH'] ?? $_ENV['NOTIFICATIONS_CONTRACTS_PATH'] ?? null;

        self::assertIsString($path);
        self::assertDirectoryExists($path);
        self::assertNotEmpty(glob($path.'/*.v1.json') ?: [], 'По пути из окружения лежат схемы v1.');
        self::assertSame([], glob($path.'/*.v2.json') ?: [], 'Схем v2 в общем каталоге нет.');
    }
}
