<?php

declare(strict_types=1);

namespace App\Domain\Dispatch\Contracts;

use App\Domain\Dispatch\CourierCandidate;
use App\Domain\Dispatch\SelectionContext;

/**
 * Правило подбора курьера (FR-DSP-121).
 *
 * Правило упорядочивает уже отфильтрованных кандидатов: жёсткие фильтры живут
 * в сценарии и одинаковы для всех правил. Новое правило добавляется классом
 * и регистрацией — вызывающий код не меняется (FR-DSP-126).
 */
interface CourierSelectionStrategy
{
    /**
     * @param list<CourierCandidate> $candidates
     *
     * @return list<CourierCandidate> кандидаты от лучшего к худшему
     */
    public function rank(array $candidates, SelectionContext $context): array;
}
