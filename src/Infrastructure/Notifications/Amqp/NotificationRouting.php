<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Amqp;

/**
 * Таблица маршрутизации событий: префикс типа события → домен брокера.
 *
 * Ключ публикации строится как «домен и полный тип события»: `order.created`
 * уходит ключом `orders.order.created`. Таблица приходит строкой конфигурации
 * `courier.notifications.routing` в том же виде, что у сервиса оповещений:
 * `order=orders,courier=orders,user=contacts,notification=notifications`.
 * Литералов доменов в коде нет.
 *
 * Неизвестный префикс — ошибка маршрутизации, а не повод публиковать наугад:
 * исключение оставляет строку журнала неопубликованной.
 */
final readonly class NotificationRouting
{
    /**
     * @param array<string, string> $table
     */
    private function __construct(private array $table)
    {
    }

    /**
     * Разбирает строку «префикс=домен» через запятую.
     *
     * @throws \InvalidArgumentException если запись пуста или некорректна
     */
    public static function fromConfig(string $table): self
    {
        $normalized = [];

        foreach (explode(',', $table) as $pair) {
            $pair = trim($pair);

            if ('' === $pair) {
                continue;
            }

            [$prefix, $domain] = array_pad(explode('=', $pair, 2), 2, '');
            $prefix = trim($prefix);
            $domain = trim($domain);

            if ('' === $prefix || '' === $domain) {
                throw new \InvalidArgumentException(\sprintf('Запись "%s" в маршрутизации событий не вида «префикс=домен».', $pair));
            }

            if (str_contains($prefix, '.') || str_contains($domain, '.')) {
                throw new \InvalidArgumentException('Префикс и домен маршрутизации не должны содержать точек.');
            }

            $normalized[$prefix] = $domain;
        }

        if ([] === $normalized) {
            throw new \InvalidArgumentException('Таблица маршрутизации событий пуста.');
        }

        return new self($normalized);
    }

    /**
     * Ключ публикации «домен и полный тип события».
     *
     * @throws UnroutableEvent если префикс типа события не описан
     */
    public function routingKey(string $eventType): string
    {
        $eventType = trim($eventType);
        $position = strpos($eventType, '.');

        if (false === $position || '' === trim(substr($eventType, 0, $position))) {
            throw new UnroutableEvent(\sprintf('Тип события "%s" не содержит домена.', $eventType));
        }

        $prefix = substr($eventType, 0, $position);

        if (!isset($this->table[$prefix])) {
            throw new UnroutableEvent(\sprintf('Домен события "%s" не описан в таблице маршрутизации.', $prefix));
        }

        return $this->table[$prefix].'.'.$eventType;
    }
}
