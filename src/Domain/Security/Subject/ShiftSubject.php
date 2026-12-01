<?php

declare(strict_types=1);

namespace App\Domain\Security\Subject;

/**
 * Смена как субъект проверки прав: курьер управляет только своей сменой.
 */
interface ShiftSubject
{
    /**
     * Идентификатор курьера, которому принадлежит смена.
     */
    public function courierId(): string;
}
