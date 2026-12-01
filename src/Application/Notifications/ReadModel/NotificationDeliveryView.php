<?php

declare(strict_types=1);

namespace App\Application\Notifications\ReadModel;

/**
 * Последняя доставка уведомления в карточке заказа.
 *
 * Готовые значения для интерфейса: канал и статус переводятся ключами
 * `notifications.delivery.*`, время печатается в часовом поясе приложения.
 */
final readonly class NotificationDeliveryView
{
    public function __construct(
        public string $channel,
        public string $status,
        public int $attempt,
        public ?string $errorCode,
        public \DateTimeImmutable $occurredAt,
        private string $timezone,
    ) {
    }

    public function occurredAtLabel(): string
    {
        return $this->occurredAt->setTimezone(new \DateTimeZone($this->timezone))->format('d.m.Y H:i');
    }

    public function hasError(): bool
    {
        return null !== $this->errorCode && '' !== $this->errorCode;
    }
}
