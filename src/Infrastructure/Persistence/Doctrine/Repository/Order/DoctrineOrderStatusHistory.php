<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Order;

use App\Application\Order\Port\OrderStatusHistory;
use App\Domain\Order\OrderStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderStatusHistoryRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Запись первой строки истории статусов при создании заказа.
 *
 * Прежнего статуса нет: заказ рождается в статусе «создан». Автор — отправитель,
 * если действие инициировано человеком.
 */
final readonly class DoctrineOrderStatusHistory implements OrderStatusHistory
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function appendInitial(string $orderId, ?string $authorId, \DateTimeImmutable $occurredAt): void
    {
        $order = $this->entityManager->getRepository(OrderRecord::class)->find(Uuid::fromString($orderId));

        if (!$order instanceof OrderRecord) {
            throw new \DomainException(\sprintf('Заказ "%s" не найден при записи истории.', $orderId));
        }

        $author = null !== $authorId && Uuid::isValid($authorId)
            ? $this->entityManager->getReference(UserRecord::class, Uuid::fromString($authorId))
            : null;

        $this->entityManager->persist(new OrderStatusHistoryRecord(
            Uuid::v7(),
            $order,
            null,
            OrderStatus::Created,
            $author,
            $occurredAt,
        ));
    }
}
