<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Domain\Order\TransitionAuthor;

/**
 * Автор действия для истории статусов.
 *
 * Порт без зависимостей от фреймворка: сценариям нужен готовый автор, а кто
 * именно действует, знает инфраструктура безопасности. Благодаря этому
 * Presentation не проверяет роли сам (решение принимает Voter).
 */
interface CurrentAuthor
{
    public function dispatcher(): TransitionAuthor;

    public function sender(): TransitionAuthor;
}
