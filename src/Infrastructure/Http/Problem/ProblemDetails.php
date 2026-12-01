<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Problem;

/**
 * Описание ошибки в терминах RFC 7807 до сериализации.
 */
final readonly class ProblemDetails
{
    /**
     * @param list<array{field: string, message: string}> $errors
     */
    public function __construct(
        public int $status,
        public string $code,
        public string $title,
        public string $detail,
        public array $errors = [],
    ) {
    }
}
