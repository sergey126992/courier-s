<?php

declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * Доменная ошибка, которая уточняет, какое поле запроса её вызвало.
 *
 * Домен не знает формата ответа: он сообщает только имя поля и предметные
 * значения (предел веса, радиус, поддерживаемые виды транспорта),
 * а HTTP-слой раскладывает их в единый формат ошибки.
 */
interface ProblemDetailsProvider
{
    /**
     * Поле запроса, к которому относится ошибка, и её предметные подробности.
     *
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array;
}
