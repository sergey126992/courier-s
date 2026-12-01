<?php

declare(strict_types=1);

namespace App\Domain\Tracking\Exception;

use App\Domain\Exception\DomainException;

/**
 * Подпись публичной ссылки неверна или срок истёк (FR-TRK-135).
 *
 * Проверка выполняется до чтения данных: клиент не узнаёт, существует ли заказ.
 */
final class InvalidTrackingSignature extends DomainException
{
    public static function create(): self
    {
        return new self('Ссылка трекинга недействительна или устарела.', 'INVALID_SIGNATURE');
    }
}
