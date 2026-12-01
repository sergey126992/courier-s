<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Индикатор загрузки.
 *
 * Текст озвучивается статусом `role="status"`, поэтому пользователь
 * скринридера узнаёт о фоновой работе без визуального спиннера.
 */
#[AsTwigComponent('ui:loading')]
final class Loading
{
    public string $labelKey = 'ui.loading.label';
    public string $size = 'md';
}
