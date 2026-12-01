<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Прокручиваемая область — единственный разрешённый способ прокрутки.
 *
 * Ограничение по высоте задаётся вариантом, поэтому родительский макет не
 * «прыгает» от длинного содержимого. Область получает `tabindex="0"` и
 * доступное имя: до неё можно добраться клавиатурой и прокрутить стрелками.
 */
#[AsTwigComponent('ui:scroll_area')]
final class ScrollArea
{
    public string $maxHeight = 'md';

    public string $ariaLabelKey = 'ui.scroll_area.label';

    public function heightClasses(): string
    {
        return match ($this->maxHeight) {
            'sm' => 'max-h-40',
            'lg' => 'max-h-[32rem]',
            default => 'max-h-64',
        };
    }
}
