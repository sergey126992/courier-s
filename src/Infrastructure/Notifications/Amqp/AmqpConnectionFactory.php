<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Amqp;

use PhpAmqpLib\Connection\AMQPStreamConnection;

/**
 * Соединение с брокером по адресу из конфигурации.
 *
 * Адрес с доступом никогда не попадает в журнал и ошибки: наружу уходит только
 * безопасный текст. Таймаут ограничивает установку соединения и чтение.
 */
final readonly class AmqpConnectionFactory
{
    private const int DEFAULT_PORT = 5672;

    private const string DEFAULT_VHOST = '/';

    public function connect(string $amqpUrl, float $timeout): AMQPStreamConnection
    {
        /** @var array{host?: string, port?: int, user?: string, pass?: string, path?: string}|false $parts */
        $parts = parse_url($amqpUrl);

        if (false === $parts || !isset($parts['host'])) {
            throw new EventPublishFailed('Адрес брокера задан неверно.');
        }

        $vhost = trim((string) ($parts['path'] ?? ''), '/');
        $limit = max(1.0, $timeout);

        return new AMQPStreamConnection(
            $parts['host'],
            $parts['port'] ?? self::DEFAULT_PORT,
            urldecode($parts['user'] ?? 'guest'),
            urldecode($parts['pass'] ?? 'guest'),
            '' === $vhost ? self::DEFAULT_VHOST : $vhost,
            false,
            'AMQPLAIN',
            null,
            'en_US',
            $limit,
            $limit,
        );
    }
}
