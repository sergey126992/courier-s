<?php

declare(strict_types=1);

namespace App\Application\Messaging\Message;

/**
 * Команда: опубликовать пачку журнала исходящих событий (пункт 26 плана).
 *
 * Сообщение идемпотентно по своей природе: публикатор помечает строки
 * опубликованными, поэтому повторный запуск ничего не задваивает.
 */
final readonly class PublishOutboxMessages
{
}
