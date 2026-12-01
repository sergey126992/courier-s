<?php

declare(strict_types=1);

namespace App\Domain\Security\Subject;

/**
 * Назначение курьера как субъект проверки прав.
 */
interface AssignmentSubject
{
    /**
     * Идентификатор курьера, которому назначен заказ.
     */
    public function courierId(): string;
}
