<?php

declare(strict_types=1);

namespace App\Tests\Integration\Notifications;

use App\Application\Notifications\Port\NotifierIdentifiers;
use App\Domain\Notifications\Exception\NotifierIdentityMissing;
use App\Infrastructure\Notifications\NotifierIdResolver;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Числовые псевдоидентификаторы `notifier_id` (пункт 36 плана, ADR-0012).
 *
 * Значение выдаёт последовательность в базе, поэтому оно стабильно между
 * событиями одной сущности. Резолвер кэширует его в пределах запроса,
 * а неизвестная сущность даёт доменное исключение: событие не публикуется,
 * но остаётся в журнале.
 */
final class NotifierIdResolverTest extends KernelTestCase
{
    use DispatchScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itResolvesNumericIdentifiersForUserAndOrder(): void
    {
        $this->zone('center');
        $senderId = $this->actor('notifier-id-sender@example.com');
        $order = $this->createOrder($senderId);
        $resolver = $this->resolver();

        $userNotifierId = $resolver->forUser($senderId);
        $orderNotifierId = $resolver->forOrder($order->id());

        self::assertGreaterThan(0, $userNotifierId);
        self::assertGreaterThan(0, $orderNotifierId);
        self::assertSame(
            (int) $this->connection()->fetchOne('SELECT notifier_id FROM users WHERE id = :id', ['id' => $senderId]),
            $userNotifierId,
        );
        self::assertSame(
            (int) $this->connection()->fetchOne('SELECT notifier_id FROM orders WHERE id = :id', ['id' => $order->id()]),
            $orderNotifierId,
        );
        self::assertSame($userNotifierId, $this->freshResolver()->forUser($senderId), 'Значение стабильно между запросами.');
    }

    #[Test]
    public function itCachesResolvedValueWithinRequest(): void
    {
        $senderId = $this->actor('notifier-id-cache@example.com');
        $resolver = $this->resolver();
        $value = $resolver->forUser($senderId);

        $this->connection()->executeStatement(
            'UPDATE users SET notifier_id = :value WHERE id = :id',
            ['value' => $value + 1000, 'id' => $senderId],
        );

        self::assertSame($value, $resolver->forUser($senderId), 'В пределах запроса значение берётся из кэша.');
        self::assertSame($value + 1000, $this->freshResolver()->forUser($senderId), 'Новый экземпляр читает значение из базы.');
    }

    #[Test]
    public function itFailsForUnknownOrder(): void
    {
        $this->expectException(NotifierIdentityMissing::class);
        $this->expectExceptionMessage('заказ');

        $this->resolver()->forOrder(Uuid::v7()->toRfc4122());
    }

    #[Test]
    public function itFailsForMalformedIdentifier(): void
    {
        $this->expectException(NotifierIdentityMissing::class);

        $this->resolver()->forUser('not-a-uuid');
    }

    private function resolver(): NotifierIdentifiers
    {
        $resolver = self::getContainer()->get('app.test.notifier_identifiers');
        self::assertInstanceOf(NotifierIdentifiers::class, $resolver);

        return $resolver;
    }

    private function freshResolver(): NotifierIdentifiers
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return new NotifierIdResolver($this->connection(), $entityManager);
    }

    private function connection(): Connection
    {
        return $this->dispatchEntityManager()->getConnection();
    }
}
