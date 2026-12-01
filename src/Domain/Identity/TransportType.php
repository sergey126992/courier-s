<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * Вид транспорта курьера.
 */
enum TransportType: string
{
    case OnFoot = 'on_foot';
    case Light = 'light';
    case Car = 'car';
}
