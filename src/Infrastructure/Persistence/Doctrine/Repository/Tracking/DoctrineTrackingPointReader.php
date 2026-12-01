<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Tracking;

use App\Application\Tracking\Port\TrackingPointReader;
use App\Application\Tracking\TrackingPointPage;
use App\Application\Tracking\TrackingPointView;
use App\Domain\Tracking\TrackingPointSource;
use Doctrine\DBAL\Connection;

/**
 * Чтение ленты геоточек заказа по keyset-курсору.
 *
 * Данные читаются DBAL-запросом: сущности не гидратируются, лента не тянет
 * лишние связи. Порядок — время точки, затем идентификатор.
 */
final readonly class DoctrineTrackingPointReader implements TrackingPointReader
{
    public function __construct(
        private Connection $connection,
        private string $timezone,
    ) {
    }

    public function pageForOrder(string $orderId, ?string $cursor, int $limit): TrackingPointPage
    {
        $parameters = ['order' => $orderId, 'limit' => $limit + 1];
        $keyset = '';

        if (null !== $cursor) {
            [$recordedAt, $id] = explode('|', $cursor, 2);
            $keyset = ' AND (recorded_at, id) > (:cursor_time, :cursor_id)';
            $parameters['cursor_time'] = $recordedAt;
            $parameters['cursor_id'] = $id;
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT latitude, longitude, recorded_at, source, id FROM tracking_points
             WHERE order_id = :order'.$keyset.'
             ORDER BY recorded_at ASC, id ASC
             LIMIT :limit',
            $parameters,
        );

        $hasMore = \count($rows) > $limit;

        if ($hasMore) {
            array_pop($rows);
        }

        $timezone = new \DateTimeZone($this->timezone);
        $points = [];
        $last = null;

        foreach ($rows as $row) {
            $recordedAt = (new \DateTimeImmutable((string) $row['recorded_at']))->setTimezone($timezone);
            $points[] = new TrackingPointView(
                (float) $row['latitude'],
                (float) $row['longitude'],
                $recordedAt,
                TrackingPointSource::from((string) $row['source']),
            );
            $last = $recordedAt->format('Y-m-d H:i:sP').'|'.(string) $row['id'];
        }

        return new TrackingPointPage($points, $hasMore, $hasMore ? $last : null);
    }
}
