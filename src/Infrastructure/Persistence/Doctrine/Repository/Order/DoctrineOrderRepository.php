<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Order;

use App\Application\Order\Port\OrderRepository;
use App\Domain\Order\Exception\OrderNotFound;
use App\Domain\Order\Order;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\Order\OrderMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Реализация порта заказов на Doctrine.
 *
 * Репозиторий не коммитит транзакцию: он только читает и сохраняет, а границу
 * транзакции открывает сценарий. Статус существующего заказа меняется не здесь,
 * а через порт `OrderStatusTransitions` — прямых присваиваний статуса нет.
 */
final readonly class DoctrineOrderRepository implements OrderRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderMapper $mapper,
    ) {
    }

    public function nextIdentity(): string
    {
        return Uuid::v7()->toRfc4122();
    }

    public function findById(string $id): ?Order
    {
        $record = $this->findRecord($id);

        return null === $record ? null : $this->mapper->toDomain($record);
    }

    public function get(string $id): Order
    {
        return $this->findById($id) ?? throw OrderNotFound::withId($id);
    }

    /**
     * Сохраняет новый заказ.
     *
     * Состав заказа (цена, адреса, посылка) фиксируется один раз, а статус
     * меняется только через порт смены статусов — поэтому для существующего
     * заказа сохранять нечего, и повторный вызов безопасен.
     */
    public function save(Order $order): void
    {
        if (null !== $this->findRecord($order->id())) {
            return;
        }

        $this->entityManager->persist($this->mapper->toRecord($order));
    }

    private function findRecord(string $id): ?OrderRecord
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $record = $this->entityManager->getRepository(OrderRecord::class)->find(Uuid::fromString($id));

        return $record instanceof OrderRecord ? $record : null;
    }
}
