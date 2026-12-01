<?php

declare(strict_types=1);

namespace App\Domain\Security\Subject;

/**
 * Публичная ссылка отслеживания.
 *
 * Доступ к трекингу не требует входа: право даёт корректная подпись ссылки
 * со сроком действия. Проверку подписи выполняет тот, кто создал субъект.
 */
interface TrackingLinkSubject
{
    /**
     * Код отслеживания, к которому относится ссылка.
     */
    public function trackingCode(): string;

    /**
     * Подпись верна и срок её действия не истёк.
     */
    public function hasValidSignature(): bool;
}
