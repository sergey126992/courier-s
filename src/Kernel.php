<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * Часовой пояс задаётся до загрузки контейнера, чтобы все даты
     * (включая symfony/clock) считались относительно Москвы.
     */
    public function boot(): void
    {
        date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Europe/Moscow');

        parent::boot();
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
