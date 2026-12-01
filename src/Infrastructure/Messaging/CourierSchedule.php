<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use App\Application\Messaging\Message\PublishOutboxMessages;
use App\Application\Messaging\Message\PurgeExpiredKeys;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Расписание фоновых задач (пункт 27 плана).
 *
 * Планировщик — обычный потребитель `messenger:consume scheduler_courier`:
 * расписание порождает сообщения, а их выполняет та же очередь с повторами.
 * Состояние в кэше нужно, чтобы пропущенный запуск отработал после простоя.
 */
#[AsSchedule('courier')]
final readonly class CourierSchedule implements ScheduleProviderInterface
{
    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            ->add(
                // Публикация журнала: короткий интервал, лаг виден в /health.
                RecurringMessage::every('5 seconds', new PublishOutboxMessages()),
                // Очистка истёкших ключей и отметок — раз в час.
                RecurringMessage::every('1 hour', new PurgeExpiredKeys()),
            );
    }
}
