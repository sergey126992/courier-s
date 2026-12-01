<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository\Dispatch;

use App\Application\Dispatch\CandidateSource;
use App\Application\Dispatch\Port\CandidateSourceReader;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use Doctrine\DBAL\Connection;

/**
 * Чтение данных курьеров для подбора одним запросом.
 *
 * Жёсткие фильтры применяет сценарий: здесь только сборка «сырых» данных —
 * профиль, открытая смена, её зона, последняя позиция, занятость и число
 * назначений за смену. Один запрос вместо обхода связей исключает N+1.
 */
final readonly class DoctrineCandidateSourceReader implements CandidateSourceReader
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return list<CandidateSource>
     */
    public function load(): array
    {
        $sql = <<<'SQL'
            SELECT u.id AS courier_id,
                   u.name AS courier_name,
                   p.transport_type AS transport_type,
                   p.light_transport_kind AS light_transport_kind,
                   p.is_active AS is_active,
                   s.id AS shift_id,
                   z.code AS shift_zone_code,
                   pos.latitude::float8 AS latitude,
                   pos.longitude::float8 AS longitude,
                   EXISTS (
                       SELECT 1 FROM assignments a
                       WHERE a.courier_id = u.id AND a.status IN ('assigned', 'accepted', 'picked_up')
                   ) AS busy,
                   (
                       SELECT COUNT(*) FROM assignments a2
                       WHERE a2.courier_id = u.id
                         AND s.started_at IS NOT NULL
                         AND a2.assigned_at >= s.started_at
                   )::int AS in_shift
            FROM users u
            JOIN courier_profiles p ON p.user_id = u.id
            LEFT JOIN courier_shifts s ON s.courier_id = u.id AND s.ended_at IS NULL
            LEFT JOIN zones z ON z.id = s.zone_id
            LEFT JOIN courier_last_positions pos ON pos.courier_id = u.id
            WHERE u.role = 'courier'
            ORDER BY u.id
            SQL;

        $rows = $this->connection->executeQuery($sql)->fetchAllAssociative();
        $sources = [];

        foreach ($rows as $row) {
            $kind = $row['light_transport_kind'] ?? null;
            $shiftId = $row['shift_id'] ?? null;

            $sources[] = new CandidateSource(
                (string) $row['courier_id'],
                (string) $row['courier_name'],
                TransportType::from((string) $row['transport_type']),
                \is_string($kind) ? LightTransportKind::from($kind) : null,
                (bool) $row['is_active'],
                \is_string($shiftId) ? $shiftId : null,
                \is_string($row['shift_zone_code'] ?? null) ? (string) $row['shift_zone_code'] : null,
                \is_numeric($row['latitude'] ?? null) ? (float) $row['latitude'] : null,
                \is_numeric($row['longitude'] ?? null) ? (float) $row['longitude'] : null,
                (bool) $row['busy'],
                (int) $row['in_shift'],
            );
        }

        return $sources;
    }
}
