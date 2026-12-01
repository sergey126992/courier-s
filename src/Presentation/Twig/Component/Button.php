<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Кнопка.
 *
 * Варианты различаются только ролью цвета из токенов темы, поэтому одна и та
 * же разметка работает в светлой и тёмной теме. Текст кнопки приходит ключом
 * перевода либо слотом `content`.
 */
#[AsTwigComponent('ui:button')]
final class Button
{
    public string $variant = 'primary';
    public string $type = 'button';
    public string $size = 'md';
    public bool $block = false;
    public bool $disabled = false;
    public ?string $labelKey = null;

    public function variantClasses(): string
    {
        return match ($this->variant) {
            'secondary' => 'bg-surface text-ink border border-line hover:bg-surface-muted',
            'ghost' => 'bg-transparent text-accent hover:bg-accent-soft',
            'danger' => 'bg-danger text-accent-ink hover:opacity-90',
            default => 'bg-accent text-accent-ink hover:opacity-90',
        };
    }

    public function sizeClasses(): string
    {
        return match ($this->size) {
            'sm' => 'px-3 py-1.5 text-sm',
            'lg' => 'px-5 py-3 text-base',
            default => 'px-4 py-2 text-sm',
        };
    }
}
