<?php

declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * Доменная ошибка с машиночитаемым кодом.
 *
 * Домен не знает ни HTTP, ни формата ответа: он сообщает только код,
 * а соответствие «код → HTTP-статус и текст» задаёт HTTP-слой.
 */
interface DomainExceptionInterface extends \Throwable
{
    /**
     * Машиночитаемый код, например ORDER_TRANSITION_NOT_ALLOWED.
     */
    public function errorCode(): string;
}
