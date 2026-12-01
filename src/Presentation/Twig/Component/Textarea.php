<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Многострочное поле ввода.
 */
#[AsTwigComponent('ui:textarea')]
final class Textarea
{
    public string $name = '';
    public ?string $value = null;
    public ?string $ariaLabelKey = null;
    public int $rows = 4;
    public bool $required = false;
}
