<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Модальное окно.
 *
 * Размер окна фиксирован вариантом (`size`) и не зависит от содержимого:
 * прокручивается только внутренняя область, оформленная компонентом
 * `scroll-area`. Открытие и закрытие ведёт Stimulus-контроллер `modal`,
 * который держит фокус внутри диалога.
 */
#[AsTwigComponent('ui:modal')]
final class Modal
{
    public string $id = 'modal';
    public string $titleKey = '';
    public string $size = 'md';
    public bool $open = false;

    public function sizeClasses(): string
    {
        return match ($this->size) {
            'sm' => 'max-w-md',
            'lg' => 'max-w-3xl',
            default => 'max-w-xl',
        };
    }
}
