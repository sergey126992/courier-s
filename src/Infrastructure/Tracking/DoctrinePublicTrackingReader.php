<?php

declare(strict_types=1);

namespace App\Infrastructure\Tracking;

use App\Application\Tracking\Port\PublicTrackingReader;
use App\Application\Tracking\Port\StatusLabels;
use App\Application\Tracking\PublicTrackingView;
use App\Domain\Order\Exception\OrderNotFound;
use App\Domain\Order\OrderStatus;
use Doctrine\DBAL\Connection;

/**
 * Публичный трекинг по коду: только разрешённые поля (FR-TRK-134).
 *
 * Запрос выбирает ровно то, что уходит наружу: статус, срок, район и момент
 * обновления. Адрес, координаты, цена и имя курьера не читаются вовсе,
 * поэтому «забыть вырезать» их из ответа невозможно.
 */
final readonly class DoctrinePublicTrackingReader implements PublicTrackingReader
{
    public function __construct(
        private Connection $connection,
        private StatusLabels $labels,
        private string $timezone,
    ) {
    }

    public function byTrackingCode(string $code): PublicTrackingView
    {
        $row = $this->connection->fetchAssociative(
            "SELECT status, eta_minutes, created_at, updated_at, (dropoff_address->>'district') AS district
             FROM orders WHERE tracking_code = :code",
            ['code' => $code],
        );

        if (false === $row) {
            throw OrderNotFound::withId($code);
        }

        $timezone = new \DateTimeZone($this->timezone);
        $status = OrderStatus::from((string) $row['status']);
        $createdAt = (new \DateTimeImmutable((string) $row['created_at']))->setTimezone($timezone);
        $etaMinutes = (int) $row['eta_minutes'];

        return new PublicTrackingView(
            $status,
            $this->labels->keyFor($status),
            $etaMinutes,
            $createdAt->modify(\sprintf('+%d minutes', $etaMinutes)),
            (string) $row['district'],
            (new \DateTimeImmutable((string) $row['updated_at']))->setTimezone($timezone),
        );
    }
}
