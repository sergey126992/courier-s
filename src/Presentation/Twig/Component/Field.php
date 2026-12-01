<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Обёртка поля формы: подпись, подсказка и сообщение об ошибке рядом с полем.
 *
 * Подпись связана с контролом через `for`, ошибка — через `aria-describedby`
 * и `role="alert"`, поэтому скринридер проговаривает её при фокусе.
 */
#[AsTwigComponent('ui:field')]
final class Field
{
    public string $labelKey = '';
    public string $name = '';
    public ?string $hintKey = null;
    public ?string $error = null;
    public bool $required = false;

    public function describedBy(): ?string
    {
        $ids = [];

        if (null !== $this->hintKey) {
            $ids[] = $this->name.'-hint';
        }

        if (null !== $this->error) {
            $ids[] = $this->name.'-error';
        }

        return [] === $ids ? null : implode(' ', $ids);
    }
}
