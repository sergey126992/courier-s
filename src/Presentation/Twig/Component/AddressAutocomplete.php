<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use App\Application\Geography\Port\AddressDirectory;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Автодополнение адреса.
 *
 * Пока справочник адресов не подключён (TODO пункта 32), компонент честно
 * сообщает «подсказки недоступны» и не притворяется, что ничего не найдено.
 * Клавиатурную навигацию по подсказкам ведёт Stimulus-контроллер
 * `autocomplete`.
 */
#[AsLiveComponent('AddressAutocomplete', template: 'components/address_autocomplete.html.twig')]
final class AddressAutocomplete
{
    use DefaultActionTrait;

    #[LiveProp(writable: true)]
    public string $query = '';

    #[LiveProp(writable: true)]
    public string $value = '';

    /**
     * @var list<array{value: string, label: string}>
     */
    public array $suggestions = [];

    public bool $available = true;

    public function __construct(
        private AddressDirectory $directory,
    ) {
    }

    public function mount(): void
    {
        $this->available = $this->directory->isAvailable();
    }

    #[LiveAction]
    public function search(): void
    {
        $this->available = $this->directory->isAvailable();
        $this->suggestions = $this->available ? $this->directory->search($this->query) : [];
    }

    #[LiveAction]
    public function choose(string $value): void
    {
        $this->value = $value;
        $this->suggestions = [];
    }
}
