<?php

declare(strict_types=1);

namespace App\Domain\Dispatch;

/**
 * Причина неудачной попытки доставки (FR-DSP-148).
 *
 * Список закрыт: отчётность и панель диспетчера считают по фиксированным
 * значениям, свободный текст едет отдельным комментарием.
 */
enum FailureReason: string
{
    case RecipientUnavailable = 'recipient_unavailable';
    case RecipientRefused = 'recipient_refused';
    case WrongAddress = 'wrong_address';
    case AccessDenied = 'access_denied';
    case Other = 'other';

    public function labelKey(): string
    {
        return 'failure_reason.'.$this->value;
    }
}
