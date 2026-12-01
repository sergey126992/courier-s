<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Значок статуса заказа или назначения.
 *
 * Цвет берётся из токенов статуса: `--ui-status-*`. Название статуса
 * переводится через общий ключ `status.<значение>`.
 */
#[AsTwigComponent('ui:status_badge')]
final class StatusBadge
{
    public string $status = 'created';

    /**
     * Ключ перевода названия: по умолчанию `order_status.<статус>`.
     *
     * Карточка заказа передаёт свой ключ для статусов доставки уведомления —
     * так один компонент обслуживает и статусы заказа, и статусы доставки.
     */
    public ?string $translationKey = null;

    public function toneClasses(): string
    {
        return match ($this->status) {
            'assigned' => 'bg-status-assigned-soft text-status-assigned',
            'accepted' => 'bg-status-accepted-soft text-status-accepted',
            'picked_up' => 'bg-status-picked-up-soft text-status-picked-up',
            'delivered' => 'bg-status-delivered-soft text-status-delivered',
            'cancelled' => 'bg-status-cancelled-soft text-status-cancelled',
            'failed' => 'bg-status-failed-soft text-status-failed',
            // Статус доставки «отправлено» использует токены успешной доставки.
            'sent' => 'bg-status-delivered-soft text-status-delivered',
            // Журнал сервиса оповещений: отказ сервиса — тон ошибки, «в очереди» —
            // тон предупреждения; подпись статуса остаётся текстовой.
            'error' => 'bg-status-failed-soft text-status-failed',
            'queued' => 'bg-status-picked-up-soft text-status-picked-up',
            default => 'bg-status-created-soft text-status-created',
        };
    }

    public function labelKey(): string
    {
        return $this->translationKey ?? 'order_status.'.$this->status;
    }
}
