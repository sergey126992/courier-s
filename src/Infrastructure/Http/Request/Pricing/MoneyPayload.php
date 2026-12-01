<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Pricing;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Денежная сумма в запросе: минорные единицы и код валюты.
 *
 * Код валюты проверяется по форме ISO 4217 (три заглавные латинские буквы).
 * Готовая константа `Assert\Currency` требует компонента `symfony/intl`,
 * которого в проекте нет: обращение к ней падало бы уже при загрузке
 * метаданных валидатора, поэтому форма проверяется регулярным выражением.
 */
final readonly class MoneyPayload
{
    public function __construct(
        #[Assert\NotNull(message: 'error.money.required')]
        #[Assert\Type(type: 'integer', message: 'error.money.amount_type')]
        #[Assert\PositiveOrZero(message: 'error.money.amount_negative')]
        public ?int $amount = null,
        #[Assert\Regex(pattern: '/^[A-Z]{3}$/', message: 'error.money.currency')]
        public string $currency = 'RUB',
    ) {
    }
}
