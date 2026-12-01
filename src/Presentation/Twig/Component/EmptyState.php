<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Пустое состояние: объясняет, почему список пуст и что сделать дальше.
 */
#[AsTwigComponent('ui:empty_state')]
final class EmptyState
{
    public string $titleKey = '';
    public ?string $descriptionKey = null;
}
