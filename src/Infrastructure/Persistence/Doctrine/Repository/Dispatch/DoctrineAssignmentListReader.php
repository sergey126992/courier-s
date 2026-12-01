<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Dispatch;

use App\Application\Dispatch\AssignmentListItem;
use App\Application\Dispatch\AssignmentPage;
use App\Application\Dispatch\Port\AssignmentListReader;
use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Order\OrderStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Чтение списка назначений курьера.
 *
 * Два запроса: активное назначение (оно всегда одно) и страница истории по
 * keyset-курсору. Курсор — `assigned_at|id`, поэтому страницы не пересекаются
 * и не теряют строк при новых назначениях. Сущности не гидратируются.
 */
final readonly class DoctrineAssignmentListReader implements AssignmentListReader
{
    public function __construct(
        private Connection $connection,
        private string $timezone,
    ) {
    }

    public function pageForCourier(string $courierId, ?string $cursor, int $limit): AssignmentPage
    {
        $activeStatuses = array_map(static fn (AssignmentStatus $status): string => $status->value, AssignmentStatus::active());
        $active = $this->fetch(
            'SELECT a.id, a.order_id, o.number AS order_number, a.status, o.status AS order_status, a.strategy,
                    a.distance_to_pickup_km, a.assigned_at
             FROM assignments a JOIN orders o ON o.id = a.order_id
             WHERE a.courier_id = :courier AND a.status IN (:statuses)
             ORDER BY a.assigned_at DESC LIMIT 1',
            ['courier' => $courierId, 'statuses' => $activeStatuses],
        );

        $parameters = ['courier' => $courierId, 'statuses' => $activeStatuses, 'limit' => $limit + 1];
        $keyset = '';

        if (null !== $cursor) {
            [$assignedAt, $id] = explode('|', $cursor, 2);
            $keyset = ' AND (a.assigned_at, a.id) < (:cursor_time, :cursor_id)';
            $parameters['cursor_time'] = $assignedAt;
            $parameters['cursor_id'] = $id;
        }

        $history = $this->fetch(
            'SELECT a.id, a.order_id, o.number AS order_number, a.status, o.status AS order_status, a.strategy,
                    a.distance_to_pickup_km, a.assigned_at
             FROM assignments a JOIN orders o ON o.id = a.order_id
             WHERE a.courier_id = :courier AND a.status NOT IN (:statuses)'.$keyset.'
             ORDER BY a.assigned_at DESC, a.id DESC
             LIMIT :limit',
            $parameters,
        );

        $hasMore = \count($history) > $limit;

        if ($hasMore) {
            array_pop($history);
        }

        return new AssignmentPage(
            $active,
            $history,
            $limit,
            $hasMore,
            $this->cursorOf($history[\count($history) - 1] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<AssignmentListItem>
     */
    private function fetch(string $sql, array $parameters): array
    {
        $rows = $this->connection->fetchAllAssociative($sql, $parameters, [
            'statuses' => ArrayParameterType::STRING,
        ]);

        return array_map(fn (array $row): AssignmentListItem => $this->toItem($row), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toItem(array $row): AssignmentListItem
    {
        $distance = $row['distance_to_pickup_km'];

        return new AssignmentListItem(
            (string) $row['id'],
            (string) $row['order_id'],
            (string) $row['order_number'],
            AssignmentStatus::from((string) $row['status']),
            OrderStatus::from((string) $row['order_status']),
            (string) $row['strategy'],
            null === $distance ? null : (float) $distance,
            (new \DateTimeImmutable((string) $row['assigned_at']))->setTimezone(new \DateTimeZone($this->timezone)),
        );
    }

    private function cursorOf(?AssignmentListItem $item): ?string
    {
        if (null === $item) {
            return null;
        }

        return $item->assignedAt->format('Y-m-d H:i:sP').'|'.$item->id;
    }
}
