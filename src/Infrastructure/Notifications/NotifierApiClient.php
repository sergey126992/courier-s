<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Domain\Notifications\Exception\NotificationServiceRejected;
use App\Domain\Notifications\Exception\NotificationServiceUnavailable;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Служебный HTTP-клиент сервиса оповещений.
 *
 * Один клиент на все прокси-вызовы: Bearer-токен, таймаут и число повторов
 * приходят из конфигурации, литералов в коде нет. Выключенные уведомления
 * не делают ни одного сетевого вызова. Повтор выполняется только для
 * транспорта и ответов 5xx; ответ 4xx с problem+json сразу превращается в
 * отказ с кодом сервиса (FR-NTF-453, раздел 8.3 ЧТЗ).
 */
final readonly class NotifierApiClient
{
    public function __construct(
        private HttpClientInterface $client,
        private string $token,
        private float $timeout,
        private int $retries,
        private bool $enabled,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, scalar>     $query
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     *
     * @throws NotificationServiceUnavailable
     * @throws NotificationServiceRejected
     */
    public function request(string $method, string $path, array $query = [], ?array $payload = null): array
    {
        if (!$this->enabled) {
            throw NotificationServiceUnavailable::disabled();
        }

        $url = [] === $query ? $path : $path.'?'.http_build_query($query, '', '&', \PHP_QUERY_RFC3986);
        $attempts = max(1, $this->retries + 1);

        for ($attempt = 1; $attempt <= $attempts; ++$attempt) {
            try {
                $response = $this->client->request($method, $url, $this->options($payload));
                $status = $response->getStatusCode();

                if ($status >= 500) {
                    $this->logger->warning('Notifications API failed', [
                        'path' => $path,
                        'status' => $status,
                        'attempt' => $attempt,
                    ]);

                    continue;
                }

                if ($status >= 400) {
                    throw $this->rejection($response, $path);
                }

                return $response->toArray(false);
            } catch (TransportExceptionInterface|DecodingExceptionInterface $exception) {
                // Текст исключения может содержать адрес и параметры: в журнал
                // идёт только класс ошибки, секретов в сообщениях нет.
                $this->logger->warning('Notifications API transport error', [
                    'path' => $path,
                    'attempt' => $attempt,
                    'error' => $exception::class,
                ]);
            }
        }

        throw NotificationServiceUnavailable::unreachable($attempts);
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     */
    private function options(?array $payload): array
    {
        $options = [
            'timeout' => $this->timeout,
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$this->token,
            ],
        ];

        if (null !== $payload) {
            $options['json'] = $payload;
        }

        return $options;
    }

    private function rejection(ResponseInterface $response, string $path): NotificationServiceRejected
    {
        $code = 'NOTIFICATION_API_REJECTED';

        try {
            $body = $response->toArray(false);

            if (isset($body['code']) && \is_string($body['code']) && '' !== $body['code']) {
                $code = $body['code'];
            }
        } catch (DecodingExceptionInterface) {
            // Тело без problem+json: код остаётся общим, деталей не передаём.
        }

        $this->logger->info('Notifications API rejected request', [
            'path' => $path,
            'status' => $response->getStatusCode(),
            'error_code' => $code,
        ]);

        return NotificationServiceRejected::forCode($code);
    }
}
