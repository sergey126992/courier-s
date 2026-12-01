<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Однострочное поле ввода.
 *
 * Если подписи не видно рядом (например, в компактной строке фильтра),
 * передаётся `ariaLabelKey`: поле без доступного имени недопустимо.
 */
#[AsTwigComponent('ui:input')]
final class Input
{
    public string $name = '';
    public string $type = 'text';
    public ?string $id = null;
    public ?string $value = null;
    public ?string $placeholderKey = null;
    public ?string $ariaLabelKey = null;
    public ?string $describedBy = null;
    public bool $required = false;
    public bool $invalid = false;

    public function inputClasses(): string
    {
        return $this->invalid
            ? 'border-danger bg-surface text-ink'
            : 'border-line bg-surface text-ink';
    }
}
