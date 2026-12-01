<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Флажок с подписью одной строкой.
 */
#[AsTwigComponent('ui:checkbox')]
final class Checkbox
{
    public string $name = '';
    public string $labelKey = '';
    public string $value = '1';
    public bool $checked = false;
    public bool $disabled = false;
}
