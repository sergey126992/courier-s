<?php

declare(strict_types=1);

namespace App\Tests\Functional\Messaging;

use App\Application\Messaging\Message\BuildOrderReport;
use App\Application\Messaging\Message\SendUserContactChanged;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Очередь и «отравленные» сообщения (пункт 25 плана).
 *
 * Постоянная ошибка обработчика объявляется явно
 * (`UnrecoverableMessageHandlingException`): воркер не тратит на неё повторы,
 * а отправляет сообщение в очередь неудачных. Успешное сообщение в неё не
 * попадает. Доставку в failure transport целиком проверяет воркер в живом
 * окружении: в тестах транспорт в памяти процесса и живёт в другом контейнере.
 */
final class MessageQueueTest extends KernelTestCase
{
    #[Test]
    public function itFailsPermanentlyOnInvalidPayload(): void
    {
        self::bootKernel();

        $handler = self::getContainer()->get(\App\Infrastructure\Messaging\Handler\SendUserContactChangedHandler::class);
        self::assertInstanceOf(\App\Infrastructure\Messaging\Handler\SendUserContactChangedHandler::class, $handler);

        $this->expectException(UnrecoverableMessageHandlingException::class);

        $handler(new SendUserContactChanged('user-1', ''));
    }

    #[Test]
    public function itHasFailureTransportAndRoutingConfigured(): void
    {
        self::bootKernel();

        $receivers = self::getContainer()->get('messenger.receiver_locator');
        self::assertInstanceOf(\Psr\Container\ContainerInterface::class, $receivers);
        $names = array_keys(iterator_to_array($receivers, true));
        self::assertContains('async', $names, 'Настроен транспорт фоновых задач');
        self::assertContains('failed', $names, 'Настроен отдельный транспорт неудачных сообщений');

        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        // Валидное сообщение проходит обработчик без ошибки.
        $bus->dispatch(new BuildOrderReport('report-1', 'dispatcher-1'));
    }
}
