<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Amqp;

/**
 * Брокер не принял публикацию: нет соединения, подтверждения или истёк таймаут.
 *
 * Публикатор журнала оставляет строку неопубликованной и повторяет её
 * с нарастающей паузой.
 */
final class EventPublishFailed extends \RuntimeException
{
}
