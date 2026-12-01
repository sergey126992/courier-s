<?php

declare(strict_types=1);

namespace App\Infrastructure\Tracking;

use App\Application\Tracking\Port\StatusLabels;
use App\Domain\Order\OrderStatus;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Подписи статусов из переводов: публичная страница и JSON говорят одинаково.
 */
final readonly class TranslatorStatusLabels implements StatusLabels
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function keyFor(OrderStatus $status): string
    {
        return $this->translator->trans('order_status.'.$status->value);
    }
}
