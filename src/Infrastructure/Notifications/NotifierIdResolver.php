<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Notifications\Port\NotifierIdentifiers;
use App\Domain\Notifications\Exception\NotifierIdentityMissing;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Числовой псевдоидентификатор из базы (`notifier_id`).
 *
 * Значение выдаёт последовательность при вставке строки, поэтому оно стабильно
 * и не зависит от порядка событий. В пределах запроса значение кэшируется:
 * одно событие и его повтор не делают лишних запросов.
 *
 * Если строка создана в текущей транзакции и ещё не записана, ожидающие
 * изменения ORM фиксируются перед чтением — иначе псевдоидентификатора
 * в базе ещё нет. Отсутствие строки — доменное исключение: событие
 * остаётся в журнале и не публикуется.
 */
final class NotifierIdResolver implements NotifierIdentifiers
{
    /**
     * @var array<string, int>
     */
    private array $resolved = [];

    /**
     * @var array<string, string|null>
     */
    private array $resolvedUuid = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function forUser(string $userId): int
    {
        return $this->resolve('users', 'пользователь', $userId);
    }

    public function forOrder(string $orderId): int
    {
        return $this->resolve('orders', 'заказ', $orderId);
    }

    public function forAssignment(string $assignmentId): int
    {
        return $this->resolve('assignments', 'назначение', $assignmentId);
    }

    public function orderUuid(int $notifierOrderId): ?string
    {
        $key = 'orders#'.$notifierOrderId;

        if (array_key_exists($key, $this->resolvedUuid)) {
            return $this->resolvedUuid[$key];
        }

        $value = $this->connection->fetchOne(
            'SELECT id FROM orders WHERE notifier_id = :id',
            ['id' => $notifierOrderId],
        );

        return $this->resolvedUuid[$key] = false === $value ? null : (string) $value;
    }

    private function resolve(string $table, string $entity, string $id): int
    {
        $key = $table.':'.$id;

        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        if (!Uuid::isValid($id)) {
            throw NotifierIdentityMissing::forEntity($entity);
        }

        $value = $this->fetch($table, $id);

        if (null === $value) {
            // Колонку заполняет последовательность при INSERT: сначала
            // фиксируем ожидающие записи ORM, затем читаем значение.
            $this->entityManager->flush();
            $value = $this->fetch($table, $id);
        }

        if (null === $value) {
            throw NotifierIdentityMissing::forEntity($entity);
        }

        return $this->resolved[$key] = $value;
    }

    private function fetch(string $table, string $id): ?int
    {
        // Имя таблицы — внутреннее значение из методов выше, не из ввода.
        $value = $this->connection->fetchOne(
            \sprintf('SELECT notifier_id FROM %s WHERE id = :id', $table),
            ['id' => $id],
        );

        return false === $value ? null : (int) $value;
    }
}
