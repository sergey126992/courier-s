<?php

declare(strict_types=1);

namespace App\DependencyInjection;

use App\Application\Dispatch\StrategyCourierSelector;
use App\Domain\Dispatch\SelectionStrategyKey;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Проверяет набор правил подбора курьера и собирает для них ленивый локатор.
 *
 * Как и у стратегий расчёта, ошибки обязаны падать на сборке контейнера:
 * пропущенное правило или ключ-опечатка останавливают `cache:warmup`,
 * `lint:container` и CI, а не приводят к «первому попавшемуся» курьеру.
 */
final class DispatchStrategyPass implements CompilerPassInterface
{
    /**
     * Тег, которым конфигурация помечает реализации правила подбора.
     */
    public const string TAG = 'app.dispatch.strategy';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(StrategyCourierSelector::class)) {
            return;
        }

        $strategies = [];
        $withoutIndex = [];

        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            $index = $this->resolveIndex($container, $id, $tags);

            if (null === $index) {
                $withoutIndex[] = $id;

                continue;
            }

            if (!\in_array($index, SelectionStrategyKey::all(), true)) {
                throw new InvalidArgumentException(\sprintf('Правило подбора "%s" объявляет ключ "%s", которого нет среди известных (%s).', $id, $index, implode(', ', SelectionStrategyKey::all())));
            }

            if (isset($strategies[$index])) {
                throw new InvalidArgumentException(\sprintf('Для правила "%s" объявлено больше одной реализации: "%s" и "%s".', $index, (string) $strategies[$index], $id));
            }

            $strategies[$index] = new Reference($id);
        }

        if ([] !== $withoutIndex) {
            throw new InvalidArgumentException(\sprintf('У правила подбора не задан ключ: добавьте #[AsTaggedItem(index: ...)] или index в тег. Сервисы: %s.', implode(', ', $withoutIndex)));
        }

        $missing = array_values(array_diff(SelectionStrategyKey::all(), array_keys($strategies)));

        if ([] !== $missing) {
            throw new InvalidArgumentException(\sprintf('Нет реализации правила подбора: %s.', implode(', ', $missing)));
        }

        $locator = ServiceLocatorTagPass::register($container, $strategies);

        $container->getDefinition(StrategyCourierSelector::class)->setArgument('$strategies', $locator);

        // Набор правил виден через тег: `debug:container --tag=app.dispatch.strategy`.
        $container->setParameter('courier.dispatch.strategies', array_keys($strategies));
    }

    /**
     * @param array<array<string, mixed>> $tags
     */
    private function resolveIndex(ContainerBuilder $container, string $id, array $tags): ?string
    {
        foreach ($tags as $tag) {
            if (isset($tag['index']) && \is_string($tag['index']) && '' !== $tag['index']) {
                return $tag['index'];
            }
        }

        $definition = $container->getDefinition($id);
        $class = $container->getParameterBag()->resolveValue($definition->getClass());

        if (!\is_string($class)) {
            return null;
        }

        $reflection = $container->getReflectionClass($class);

        foreach ($reflection?->getAttributes(AsTaggedItem::class) ?? [] as $attribute) {
            /** @var AsTaggedItem $item */
            $item = $attribute->newInstance();

            if (null !== $item->index && '' !== $item->index) {
                return $item->index;
            }
        }

        return null;
    }
}
