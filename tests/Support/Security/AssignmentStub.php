<?php

declare(strict_types=1);

namespace App\Tests\Support\Security;

use App\Domain\Security\Subject\AssignmentSubject;

/**
 * Назначение-заглушка: только курьер, как требует интерфейс-субъект.
 */
final readonly class AssignmentStub implements AssignmentSubject
{
    public function __construct(private string $courierId)
    {
    }

    public function courierId(): string
    {
        return $this->courierId;
    }
}
