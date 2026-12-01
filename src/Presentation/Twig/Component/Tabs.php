<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Вкладки.
 *
 * Список вкладок задаётся данными (`key` + ключ перевода), активная панель —
 * значением `active`. Переключение делает Stimulus-контроллер `tabs`:
 * стрелки перемещают фокус, `aria-selected` отражает выбор.
 */
#[AsTwigComponent('ui:tabs')]
final class Tabs
{
    public string $active = '';

    /**
     * @var list<array{key: string, labelKey: string}>
     */
    public array $tabs = [];
}
