<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Карточка: заголовок, содержимое и область действий.
 */
#[AsTwigComponent('ui:card')]
final class Card
{
    public ?string $titleKey = null;

    public bool $muted = false;
}
