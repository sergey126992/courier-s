<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Курсорная пагинация: ссылки «назад/вперёд» без номеров страниц.
 *
 * Компонент только рисует ссылки: адреса и наличие соседних страниц
 * вычисляет вызывающая сторона.
 */
#[AsTwigComponent('ui:pagination')]
final class Pagination
{
    public ?string $prevUrl = null;
    public ?string $nextUrl = null;
    public ?int $limit = null;
}
