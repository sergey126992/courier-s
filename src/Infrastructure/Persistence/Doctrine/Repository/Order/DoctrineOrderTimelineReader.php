<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Order;

use App\Application\Order\Port\OrderTimelineReader;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * История статусов заказа одним запросом, без гидратации сущностей.
 */
final readonly class DoctrineOrderTimelineReader implements OrderTimelineReader
{
    public function __construct(
        private Connection $connection,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
    ) {
    }

    public function read(string $orderId, int $limit = 20): array
    {
        /** @var list<array{from: string|null, to: string, occurred_at: string, reason: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT from_status AS "from", to_status AS "to",
                    to_char(occurred_at AT TIME ZONE :tz, \'DD.MM.YYYY HH24:MI\') AS occurred_at,
                    reason
             FROM order_status_history
             WHERE order_id = :order
             ORDER BY occurred_at DESC
             LIMIT :limit',
            ['order' => $orderId, 'limit' => $limit, 'tz' => $this->timezone],
        );

        return $rows;
    }
}
