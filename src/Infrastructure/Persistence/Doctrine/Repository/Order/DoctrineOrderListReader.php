<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Order;

use App\Application\Order\ListOrdersQuery;
use App\Application\Order\OrderCursor;
use App\Application\Order\OrderListItem;
use App\Application\Order\OrderPage;
use App\Application\Order\Port\OrderListReader;
use App\Domain\Order\OrderStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Список заказов на DBAL без гидратации сущностей (FR-ORD-131…133, FR-ORD-136).
 *
 * Страница выбирается курсором `(created_at, id)` — без `OFFSET`: смещение
 * заставляет базу читать и отбрасывать все предыдущие строки, а на больших
 * объёмах это деградация. Один запрос на страницу, поэтому N+1 невозможен.
 */
final readonly class DoctrineOrderListReader implements OrderListReader
{
    public function __construct(
        private Connection $connection,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
    ) {
    }

    public function read(ListOrdersQuery $query): OrderPage
    {
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'o.id',
                'o.number',
                'o.tracking_code',
                'o.status',
                'o.transport_type',
                'o.light_transport_kind',
                'o.distance_km',
                'o.eta_minutes',
                'o.price_amount',
                'o.price_currency',
                'o.created_at',
            )
            ->from('orders', 'o')
            ->setMaxResults($query->limit + 1);

        // Обратная страница листает от курсора к более новым записям.
        $direction = $query->backward ? 'ASC' : 'DESC';
        $builder->orderBy('o.created_at', $direction)->addOrderBy('o.id', $direction);

        if (null !== $query->senderId) {
            $builder->andWhere('o.sender_id = :sender')->setParameter('sender', $query->senderId);
        }

        if ([] !== $query->statuses) {
            $builder
                ->andWhere('o.status IN (:statuses)')
                ->setParameter('statuses', array_map(static fn (OrderStatus $status): string => $status->value, $query->statuses), ArrayParameterType::STRING);
        }

        if (null !== $query->from) {
            $builder->andWhere('o.created_at >= :from')->setParameter('from', $query->from, Types::DATETIMETZ_IMMUTABLE);
        }

        if (null !== $query->to) {
            $builder->andWhere('o.created_at < :to')->setParameter('to', $query->to, Types::DATETIMETZ_IMMUTABLE);
        }

        if (null !== $query->cursor) {
            $comparison = $query->backward ? '>' : '<';
            $builder
                ->andWhere(\sprintf('(o.created_at, o.id) %s (:cursor_at, CAST(:cursor_id AS uuid))', $comparison))
                ->setParameter('cursor_at', $query->cursor->createdAt, Types::DATETIMETZ_IMMUTABLE)
                ->setParameter('cursor_id', $query->cursor->id);
        }

        $rows = $builder->executeQuery()->fetchAllAssociative();

        $hasMore = \count($rows) > $query->limit;
        $rows = \array_slice($rows, 0, $query->limit);

        if ($query->backward) {
            $rows = array_reverse($rows);
        }

        $items = array_map($this->toItem(...), $rows);

        return new OrderPage(
            $items,
            $query->limit,
            $hasMore,
            self::cursorFor($items, $hasMore, true),
            self::cursorFor($items, null !== $query->cursor, false),
        );
    }

    /**
     * Курсор соседней страницы: границы текущей страницы в направлении листания.
     *
     * @param list<OrderListItem> $items
     */
    private static function cursorFor(array $items, bool $exists, bool $forward): ?OrderCursor
    {
        if (!$exists || [] === $items) {
            return null;
        }

        $item = $forward ? $items[\count($items) - 1] : $items[0];

        return new OrderCursor($item->createdAt, $item->id);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toItem(array $row): OrderListItem
    {
        $lightKind = $row['light_transport_kind'] ?? null;

        return new OrderListItem(
            (string) $row['id'],
            (string) $row['number'],
            (string) $row['tracking_code'],
            OrderStatus::from((string) $row['status']),
            (string) $row['transport_type'],
            \is_string($lightKind) ? $lightKind : null,
            (float) $row['distance_km'],
            (int) $row['eta_minutes'],
            (int) $row['price_amount'],
            (string) $row['price_currency'],
            // Время отдаётся в часовом поясе приложения, а не в UTC базы.
            (new \DateTimeImmutable((string) $row['created_at']))->setTimezone(new \DateTimeZone($this->timezone)),
        );
    }
}
