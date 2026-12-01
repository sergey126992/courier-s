<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Amqp;

/**
 * Событие некуда маршрутизировать: домен не описан или у сообщения нет маршрута.
 *
 * Исключение не повторяется: повтор публикации не сделает маршрут известным.
 * Публикатор журнала помечает строку неуспешной, событие остаётся в журнале.
 */
final class UnroutableEvent extends \RuntimeException
{
}
