<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

/**
 * Ключи правил подбора курьера (FR-DSP-121…125).
 *
 * Ключи живут в домене, потому что это часть бизнес-правила: конфигурация
 * выбирает правило по ключу, а неизвестный ключ — ошибка, а не «первый
 * попавшийся» курьер.
 */
final class SelectionStrategyKey
{
    public const string NEAREST = 'nearest';
    public const string LEAST_LOADED = 'least_loaded';
    public const string BEST_ETA = 'best_eta';

    private function __construct()
    {
    }

    /**
     * Полный набор правил: по нему валидируется конфигурация и проверяется
     * полнота набора при сборке контейнера.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::NEAREST, self::LEAST_LOADED, self::BEST_ETA];
    }
}
