<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

/**
 * Настройки сервиса оповещений из секции `courier.notifications`.
 *
 * Один объект собирает имена топологии брокера, маршрутизацию и параметры
 * служебного API: потребители получают значения из конфигурации, а не из
 * окружения и не из литералов в коде. Секретов в объекте нет: токен и адрес
 * брокера — значения стенда по умолчанию, реальные приходят из своего .env.
 */
final readonly class NotificationSettings
{
    /**
     * @param array<string, string> $streams имена потоков событий (очереди сервиса)
     * @param array<string, mixed>  $api     адрес, токен, таймаут и повторы служебного API
     *
     * Обратные события: свой обмен, durable-очередь потребителя и шаблон привязки
     */
    public function __construct(
        public string $amqpUrl,
        public string $exchange,
        public string $deadLetterExchange,
        public string $deadLetterQueue,
        public array $streams,
        public string $routing,
        public float $publishTimeout,
        public int $reconnectAttempts,
        public int $reconnectDelayMs,
        public string $contractsPath,
        public array $api,
        public string $outcomesExchange,
        public string $outcomesQueue,
        public string $outcomesBinding,
        public int $outcomesPrefetch,
    ) {
    }
}
