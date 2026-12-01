<?php

declare(strict_types=1);

namespace App\Application\Dispatch\Port;

use App\Application\Dispatch\CandidateSource;

/**
 * Порт чтения данных курьеров для подбора.
 *
 * Реализация собирает всё одним запросом: профиль, открытую смену, последнюю
 * позицию и число назначений за смену.
 */
interface CandidateSourceReader
{
    /**
     * @return list<CandidateSource>
     */
    public function load(): array;
}
