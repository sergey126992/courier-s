<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Logging;

use App\Infrastructure\Http\RequestId\RequestIdContext;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;

/**
 * Добавляет request_id в контекст каждой записи лога.
 *
 * Monolog в проекте не используется, поэтому «процессор» реализован
 * декоратором стандартного логгера: работает и в dev, и в prod.
 */
#[AsDecorator('logger')]
final class RequestIdLogger extends AbstractLogger
{
    public function __construct(
        private readonly LoggerInterface $inner,
        private readonly RequestIdContext $context,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $requestId = $this->context->get();

        if (null !== $requestId && !\array_key_exists('request_id', $context)) {
            $context['request_id'] = $requestId;
        }

        $this->inner->log($level, $message, $context);
    }
}
