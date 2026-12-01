<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Tracking;

use App\Application\Tracking\Port\PositionStore;
use App\Domain\Geography\Coordinates;
use App\Domain\Tracking\Position;
use Doctrine\DBAL\Connection;

/**
 * Последние позиции на DBAL: вставка с заменой по ключу (FR-TRK-111, FR-TRK-116).
 *
 * `upsert` вместо «прочитать, потом вставить или обновить» — одна SQL-команда
 * без гонки; количество строк фиксировано ключом (назначение, курьер).
 */
final readonly class DoctrinePositionStore implements PositionStore
{
    public function __construct(
        private Connection $connection,
        private string $timezone,
    ) {
    }

    public function upsertForAssignment(string $assignmentId, string $orderId, string $courierId, Position $position): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO assignment_positions (id, assignment_id, order_id, courier_id, latitude, longitude, recorded_at)
                VALUES (gen_random_uuid(), :assignment, :order, :courier, :latitude, :longitude, :recorded_at)
                ON CONFLICT (assignment_id) DO UPDATE
                SET latitude = EXCLUDED.latitude,
                    longitude = EXCLUDED.longitude,
                    recorded_at = EXCLUDED.recorded_at
                SQL,
            [
                'assignment' => $assignmentId,
                'order' => $orderId,
                'courier' => $courierId,
                'latitude' => $position->coordinates->latitude(),
                'longitude' => $position->coordinates->longitude(),
                'recorded_at' => $position->recordedAt->format('Y-m-d H:i:sP'),
            ],
        );
    }

    public function upsertForCourier(string $courierId, Position $position): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO courier_last_positions (id, courier_id, latitude, longitude, recorded_at)
                VALUES (gen_random_uuid(), :courier, :latitude, :longitude, :recorded_at)
                ON CONFLICT (courier_id) DO UPDATE
                SET latitude = EXCLUDED.latitude,
                    longitude = EXCLUDED.longitude,
                    recorded_at = EXCLUDED.recorded_at
                SQL,
            [
                'courier' => $courierId,
                'latitude' => $position->coordinates->latitude(),
                'longitude' => $position->coordinates->longitude(),
                'recorded_at' => $position->recordedAt->format('Y-m-d H:i:sP'),
            ],
        );
    }

    public function forAssignment(string $assignmentId): ?Position
    {
        return $this->read(
            'SELECT latitude, longitude, recorded_at FROM assignment_positions WHERE assignment_id = :id',
            ['id' => $assignmentId],
        );
    }

    public function forCourier(string $courierId): ?Position
    {
        return $this->read(
            'SELECT latitude, longitude, recorded_at FROM courier_last_positions WHERE courier_id = :id',
            ['id' => $courierId],
        );
    }

    public function forOrder(string $orderId): ?Position
    {
        return $this->read(
            'SELECT latitude, longitude, recorded_at FROM assignment_positions WHERE order_id = :id ORDER BY recorded_at DESC LIMIT 1',
            ['id' => $orderId],
        );
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function read(string $sql, array $parameters): ?Position
    {
        $row = $this->connection->fetchAssociative($sql, $parameters);

        if (false === $row) {
            return null;
        }

        return new Position(
            new Coordinates((float) $row['latitude'], (float) $row['longitude']),
            (new \DateTimeImmutable((string) $row['recorded_at']))->setTimezone(new \DateTimeZone($this->timezone)),
        );
    }
}
