<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Middleware;

use App\Infrastructure\Http\RequestId\RequestIdContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/**
 * Перенос correlation_id из сообщения в контекст логов (пункт 25 плана).
 *
 * Воркер не имеет HTTP-запроса, но каждая запись лога должна быть связана с
 * исходным запросом, поэтому идентификатор кладётся в тот же контекст, что и
 * `request_id`.
 */
final readonly class CorrelationIdMiddleware implements MiddlewareInterface
{
    public function __construct(
        private RequestIdContext $context,
        private LoggerInterface $logger,
    ) {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $correlationId = $this->correlationId($envelope);

        if (null !== $correlationId) {
            $this->context->set($correlationId);
            $this->logger->debug('Message correlation', ['correlation_id' => $correlationId]);
        }

        return $stack->next()->handle($envelope, $stack);
    }

    /**
     * Идентификатор берётся из штампа транспорта: так его проставляет продюсер.
     */
    private function correlationId(Envelope $envelope): ?string
    {
        foreach ($envelope->all() as $stamps) {
            foreach ($stamps as $stamp) {
                if (method_exists($stamp, 'getHeaders')) {
                    $headers = $stamp->getHeaders();

                    if (\is_array($headers)) {
                        $value = $headers['correlation_id'] ?? $headers['X-Correlation-Id'] ?? null;

                        if (\is_string($value) && '' !== $value) {
                            return $value;
                        }
                    }
                }
            }
        }

        return null;
    }
}
