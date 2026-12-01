<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Infrastructure\Http\Logging\RequestIdLogger;
use App\Infrastructure\Http\RequestId\RequestIdContext;
use App\Tests\Support\CollectingLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * request_id попадает в контекст каждой записи лога.
 */
final class RequestIdLoggerTest extends TestCase
{
    #[Test]
    public function itAddsRequestIdToLogContext(): void
    {
        $context = new RequestIdContext();
        $context->set('0192f0a0-1111-7000-8000-000000000001');

        $inner = new CollectingLogger();
        $logger = new RequestIdLogger($inner, $context);

        $logger->info('Сообщение', ['order' => 42]);

        self::assertCount(1, $inner->records);
        self::assertSame('0192f0a0-1111-7000-8000-000000000001', $inner->records[0]['context']['request_id']);
        self::assertSame(42, $inner->records[0]['context']['order']);
    }

    #[Test]
    public function itKeepsExplicitRequestId(): void
    {
        $context = new RequestIdContext();
        $context->set('generated-id-0001');

        $inner = new CollectingLogger();
        $logger = new RequestIdLogger($inner, $context);

        $logger->log(LogLevel::ERROR, 'Ошибка', ['request_id' => 'explicit-id-0001']);

        self::assertSame('explicit-id-0001', $inner->records[0]['context']['request_id']);
    }

    #[Test]
    public function itDoesNotAddRequestIdOutsideRequest(): void
    {
        $inner = new CollectingLogger();
        $logger = new RequestIdLogger($inner, new RequestIdContext());

        $logger->warning('Без запроса');

        self::assertArrayNotHasKey('request_id', $inner->records[0]['context']);
    }
}
