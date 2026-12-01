<?php

declare(strict_types=1);

namespace App\Tests\Unit\Messaging;

use App\Application\Messaging\Message\PublishOutboxMessages;
use App\Application\Messaging\Message\PurgeExpiredKeys;
use App\Infrastructure\Messaging\CourierSchedule;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\PeriodicalTrigger;

/**
 * Расписание фоновых задач (пункт 27 плана).
 */
final class CourierScheduleTest extends TestCase
{
    #[Test]
    public function itContainsExpectedRecurringMessages(): void
    {
        $schedule = (new CourierSchedule(new ArrayAdapter()))->getSchedule();
        $messages = $schedule->getRecurringMessages();

        self::assertCount(2, $messages);

        $byClass = [];

        foreach ($messages as $recurring) {
            $trigger = $recurring->getTrigger();
            self::assertInstanceOf(PeriodicalTrigger::class, $trigger);

            $context = new MessageContext('courier', $recurring->getId(), $trigger, new \DateTimeImmutable('2026-11-23 10:00:00'));

            foreach ($recurring->getMessages($context) as $message) {
                $byClass[$message::class] = $trigger->__toString();
            }
        }

        self::assertArrayHasKey(PublishOutboxMessages::class, $byClass);
        self::assertArrayHasKey(PurgeExpiredKeys::class, $byClass);
        self::assertStringContainsString('5 seconds', (string) ($byClass[PublishOutboxMessages::class] ?? ''));
        self::assertStringContainsString('1 hour', (string) ($byClass[PurgeExpiredKeys::class] ?? ''));
    }
}
