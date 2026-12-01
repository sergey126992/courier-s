<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Dispatch;

use App\Infrastructure\Http\Request\Common\ChoiceValues;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Параметры списка кандидатов (ЧТЗ 8.2).
 *
 * Правило можно запросить явно: неизвестное значение — ошибка формата,
 * а не «правило по умолчанию».
 */
final readonly class CandidateQuery
{
    public function __construct(
        #[Assert\Choice(callback: [ChoiceValues::class, 'selectionStrategies'], message: 'error.strategy.choice')]
        public ?string $strategy = null,
    ) {
    }
}
