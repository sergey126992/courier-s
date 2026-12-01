<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

/**
 * Страница списка назначений: только данные, ссылки собирает HTTP-слой.
 */
final readonly class AssignmentPage
{
    /**
     * @param list<AssignmentListItem> $items
     * @param list<AssignmentListItem> $active активное назначение (не более одного)
     */
    public function __construct(
        public array $active,
        public array $items,
        public int $perPage,
        public bool $hasMore,
        public ?string $nextCursor,
    ) {
    }
}
