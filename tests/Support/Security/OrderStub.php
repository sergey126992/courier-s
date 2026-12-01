<?php

declare(strict_types=1);

namespace App\Tests\Support\Security;

use App\Domain\Security\Subject\OrderSubject;

/**
 * Заказ-заглушка: только владелец, как требует интерфейс-субъект.
 */
final readonly class OrderStub implements OrderSubject
{
    public function __construct(private string $ownerId)
    {
    }

    public function ownerId(): string
    {
        return $this->ownerId;
    }
}
