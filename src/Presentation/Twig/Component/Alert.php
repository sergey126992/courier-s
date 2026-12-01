<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Уведомление.
 *
 * Область с `aria-live` объявляет сообщение, не уводя фокус: это важно для
 * ошибок фоновых действий и подтверждений.
 */
#[AsTwigComponent('ui:alert')]
final class Alert
{
    public string $tone = 'info';
    public ?string $titleKey = null;
    public string $messageKey = '';
    public bool $live = true;

    public function toneClasses(): string
    {
        return match ($this->tone) {
            'success' => 'bg-success-soft text-success border-success',
            'warning' => 'bg-warning-soft text-warning border-warning',
            'danger' => 'bg-danger-soft text-danger border-danger',
            default => 'bg-info-soft text-info border-info',
        };
    }

    public function liveMode(): string
    {
        if (!$this->live) {
            return 'off';
        }

        return 'danger' === $this->tone || 'warning' === $this->tone ? 'assertive' : 'polite';
    }
}
