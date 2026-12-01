<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Dispatch;

use App\Infrastructure\Http\Request\Common\ChoiceValues;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Запрос на назначение курьера (ЧТЗ 8.2).
 *
 * Курьер указывается явно либо выбирается правилом; правила нет в запросе —
 * берётся значение конфигурации.
 */
final readonly class AssignCourierRequest
{
    public function __construct(
        #[Assert\Uuid(message: 'error.courier_id.uuid')]
        public ?string $courier_id = null,
        #[Assert\Choice(callback: [ChoiceValues::class, 'selectionStrategies'], message: 'error.strategy.choice')]
        public ?string $strategy = null,
    ) {
    }
}
