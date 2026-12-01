<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Exception;

use App\Domain\Exception\DomainException;
use App\Domain\Exception\ProblemDetailsProvider;
use App\Domain\Identity\TransportType;

/**
 * Для выбранного транспорта нет правила расчёта.
 */
final class UnsupportedTransport extends DomainException implements ProblemDetailsProvider
{
    private function __construct(
        string $message,
        private readonly TransportType $transport,
    ) {
        parent::__construct($message, 'UNSUPPORTED_TRANSPORT');
    }

    public static function forTransport(TransportType $transport): self
    {
        return new self(
            \sprintf('Транспорт «%s» не поддерживается расчётом.', $transport->value),
            $transport,
        );
    }

    /**
     * Тип транспорта, оставшийся без стратегии.
     */
    /**
     * Ошибка относится к полю транспорта: клиент получает поддерживаемые виды.
     *
     * @return array{field: string, details: array<string, mixed>}
     */
    public function problemDetails(): array
    {
        return [
            'field' => 'transport',
            'details' => [
                'transport' => $this->transport->value,
                'supported' => array_map(
                    static fn (TransportType $type): string => $type->value,
                    TransportType::cases(),
                ),
            ],
        ];
    }

    /**
     * Тип транспорта, оставшийся без стратегии.
     */
    public function transport(): TransportType
    {
        return $this->transport;
    }
}
