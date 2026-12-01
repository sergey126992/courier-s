<?php

declare(strict_types=1);

namespace App\Tests\Support\Security;

use App\Domain\Security\Subject\ReportSubject;

/**
 * Отчёт-заглушка: содержимое не важно, решение принимается по роли.
 */
final readonly class ReportStub implements ReportSubject
{
}
