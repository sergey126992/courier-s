<?php

declare(strict_types=1);

namespace App\Domain\Identity\Event;

/**
 * Доменное событие: у пользователя изменились контактные данные (`user.contact_changed`).
 *
 * Единственный контракт с персональными данными: публикуется только в поток `events.contacts`
 * и не логируется. Пока в сценариях нет смены email — событие готово к подключению там, где
 * контакты начнут меняться, и покрыто контрактным тестом фабрики и валидатора.
 */
final readonly class UserContactChanged
{
    public function __construct(
        public string $userId,
        public string $email,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
