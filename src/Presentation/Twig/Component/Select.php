<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Выпадающий список.
 *
 * Варианты передаются парами «значение → ключ перевода»: тексты не
 * дублируются в шаблонах и переводятся вместе со всем интерфейсом.
 */
#[AsTwigComponent('ui:select')]
final class Select
{
    public string $name = '';
    public ?string $value = null;
    public ?string $ariaLabelKey = null;
    public bool $required = false;
    public bool $invalid = false;

    /**
     * @var array<string, string> значение => ключ перевода
     */
    public array $options = [];
}
