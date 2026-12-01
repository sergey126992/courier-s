<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Domain\Dispatch\Contracts\CourierSelectionStrategy;
use App\Domain\Dispatch\CourierCandidate;
use App\Domain\Dispatch\Exception\UnknownSelectionStrategy;
use App\Domain\Dispatch\SelectionContext;
use Psr\Container\ContainerInterface;

/**
 * Выбор правила подбора по ключу через ленивый локатор (FR-DSP-121…126).
 *
 * Набор правил приходит локатором: новый класс подключается регистрацией,
 * а вызывающий код не меняется. Ключ, для которого нет правила, — ошибка,
 * «первый попавшийся» кандидат не назначается.
 */
final readonly class StrategyCourierSelector
{
    /**
     * @param ContainerInterface $strategies локатор правил по ключу
     */
    public function __construct(
        private ContainerInterface $strategies,
    ) {
    }

    /**
     * @param list<CourierCandidate> $candidates
     *
     * @return list<CourierCandidate>
     *
     * @throws UnknownSelectionStrategy правило не зарегистрировано
     */
    public function rank(string $key, array $candidates, SelectionContext $context): array
    {
        if (!$this->strategies->has($key)) {
            throw UnknownSelectionStrategy::forKey($key);
        }

        $strategy = $this->strategies->get($key);

        if (!$strategy instanceof CourierSelectionStrategy) {
            throw new \LogicException(\sprintf('Сервис подбора "%s" не реализует контракт правила.', $key));
        }

        return $strategy->rank($candidates, $context);
    }
}
