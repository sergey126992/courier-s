<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Dispatch;

use App\Domain\Dispatch\CandidateSelection;
use App\Domain\Dispatch\CourierCandidate;

/**
 * Список кандидатов на заказ (FR-DSP-117).
 *
 * Порядок строк — это и есть результат правила подбора: диспетчер видит,
 * кого приложение считает лучшим и почему (имя правила в ответе).
 */
final class CourierCandidateResponse
{
    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function list(CandidateSelection $selection, int $limit): array
    {
        return [
            'data' => array_map(
                static fn (CourierCandidate $candidate): array => [
                    'courier_id' => $candidate->courierId(),
                    'name' => $candidate->profile->name(),
                    'transport' => $candidate->transport()->value,
                    'light_vehicle_kind' => $candidate->lightTransportKind()?->value,
                    'distance_to_pickup_km' => $candidate->distanceToPickupKm,
                    'assignments_in_shift' => $candidate->assignmentsInShift,
                ],
                $selection->limitedTo($limit),
            ),
            'strategy' => $selection->strategy,
        ];
    }
}
