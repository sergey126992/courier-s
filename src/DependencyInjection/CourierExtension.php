<?php

declare(strict_types=1);

namespace App\DependencyInjection;

use App\Domain\Pricing\TransportParams;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

/**
 * Читает секцию `courier:` и раскладывает её в параметры контейнера.
 *
 * Алиас расширения выводится из имени класса: `courier`.
 */
final class CourierExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter('courier.default_locale', $config['default_locale']);
        $container->setParameter('courier.default_currency', $config['default_currency']);
        $container->setParameter('courier.timezone', $config['timezone']);
        $container->setParameter('courier.password_reset_ttl', $config['password_reset_ttl']);

        foreach ($config['rate_limits'] as $name => $limit) {
            $container->setParameter(\sprintf('courier.rate_limits.%s.limit', $name), $limit['limit']);
            $container->setParameter(\sprintf('courier.rate_limits.%s.interval', $name), $limit['interval']);
        }

        $container->setParameter('courier.orders.requested_at_tolerance', $config['orders']['requested_at_tolerance']);
        $container->setParameter('courier.orders.list.default_limit', $config['orders']['list']['default_limit']);
        $container->setParameter('courier.orders.list.max_limit', $config['orders']['list']['max_limit']);
        $container->setParameter('courier.idempotency.ttl', $config['idempotency']['ttl']);
        $container->setParameter('courier.tracking.recorded_at_tolerance', $config['tracking']['recorded_at_tolerance']);
        $container->setParameter('courier.tracking.link_ttl_hours', $config['tracking']['link_ttl_hours']);
        $container->setParameter('courier.tracking.public_cache_ttl', $config['tracking']['public_cache_ttl']);
        $container->setParameter('courier.tracking.cache_ttl', $config['tracking']['cache_ttl']);
        foreach (['batch_size', 'max_attempts', 'retry_backoff_seconds', 'lag_degraded_seconds', 'lag_fail_seconds'] as $key) {
            $container->setParameter(\sprintf('courier.outbox.%s', $key), $config['outbox'][$key]);
        }

        $container->setParameter('courier.pricing', $config['pricing']);
        $container->setParameter('courier.reporting.currency', $config['reporting']['currency']);
        $container->setParameter('courier.reporting.max_period_days', $config['reporting']['max_period_days']);
        $container->setParameter('courier.reporting.benchmark_orders', $config['reporting']['benchmark_orders']);
        $container->setParameter('courier.inbox.ttl', $config['inbox']['ttl']);
        $this->registerNotifications($container, $config['notifications']);
        $container->setParameter('courier.dispatch.strategy', $config['dispatch']['strategy']);
        $container->setParameter('courier.dispatch.candidates_limit', $config['dispatch']['candidates_limit']);
        $container->setParameter('courier.demo.password', $config['demo']['password']);
        $container->setParameter('courier.demo.environments', $config['demo']['environments']);

        /** @var array{detour_factor: float, cache_ttl: int, cache_precision: int, lock_wait_seconds: float} $distance */
        $distance = $config['geography']['distance'];

        foreach ($distance as $name => $value) {
            $container->setParameter(\sprintf('courier.geography.distance.%s', $name), $value);
        }

        /** @var array{peak_hours: list<string>, transports?: array<string, array<string, mixed>>} $pricing */
        $pricing = $config['pricing'];

        $this->registerTransportParams($container, $pricing, (string) $config['timezone']);
    }

    /**
     * Раскладывает параметры сервиса оповещений из секции `courier.notifications`.
     *
     * Здесь только строковые значения: семантическая конфигурация расширений
     * не поддерживает подстановки вида `%env(int:…)` (Symfony отвергает их для
     * типизированных узлов). Числовые и булевы значения читаются процессорами
     * env прямо в аргументах сервисов (config/services.yaml), а дерево выше
     * задаёт безопасные значения по умолчанию и их проверку.
     *
     * @param array<string, mixed> $notifications
     */
    private function registerNotifications(ContainerBuilder $container, array $notifications): void
    {
        $container->setParameter('courier.notifications.amqp_url', (string) $notifications['amqp_url']);
        $container->setParameter('courier.notifications.exchange', (string) $notifications['exchange']);
        $container->setParameter('courier.notifications.dlx_exchange', (string) $notifications['dlx_exchange']);
        $container->setParameter('courier.notifications.dlq_queue', (string) $notifications['dlq_queue']);
        $container->setParameter('courier.notifications.contracts_path', (string) $notifications['contracts_path']);

        /** @var array<string, string> $streams */
        $streams = $notifications['streams'];

        foreach ($streams as $name => $value) {
            $container->setParameter(\sprintf('courier.notifications.streams.%s', $name), (string) $value);
        }

        // Строку «префикс=домен» разбирает фабрика NotificationRouting во время
        // выполнения: на сборке контейнера здесь ещё стоит подстановка env.
        $container->setParameter('courier.notifications.routing', (string) $notifications['routing']);

        /** @var array{base_url: string, token: string, timeout: float, retries: int} $api */
        $api = $notifications['api'];
        $container->setParameter('courier.notifications.api.base_url', (string) $api['base_url']);
        $container->setParameter('courier.notifications.api.token', (string) $api['token']);
        // Таймаут и повторы остаются подстановками env: типизированные узлы
        // конфигурации принимают placeholder своего типа, значение читается
        // при первом обращении к параметру.
        $container->setParameter('courier.notifications.api.timeout', $api['timeout']);
        $container->setParameter('courier.notifications.api.retries', $api['retries']);
        $container->setParameter('courier.notifications.enabled', $notifications['enabled']);

        /** @var array{exchange: string, queue: string, binding: string, prefetch: int} $outcomes */
        $outcomes = $notifications['outcomes'];
        $container->setParameter('courier.notifications.outcomes.exchange', (string) $outcomes['exchange']);
        $container->setParameter('courier.notifications.outcomes.queue', (string) $outcomes['queue']);
        $container->setParameter('courier.notifications.outcomes.binding', (string) $outcomes['binding']);
        $container->setParameter('courier.notifications.outcomes.prefetch', (int) $outcomes['prefetch']);
    }

    /**
     * Создаёт по одному значению TransportParams на каждый вид транспорта.
     *
     * Стратегии получают своё значение через явный аргумент в services.yaml,
     * поэтому параметры не превращаются в глобальные «магические» сервисы.
     * Некорректный интервал часа пик падает здесь, на сборке контейнера.
     */
    /**
     * @param array{peak_hours: list<string>, transports?: array<string, array<string, mixed>>} $pricing
     */
    private function registerTransportParams(ContainerBuilder $container, array $pricing, string $timezone): void
    {
        $peakHours = $pricing['peak_hours'];
        $container->setParameter('courier.pricing.peak_hours', $peakHours);

        // Транспортные параметры могут отсутствовать в узкой конфигурации
        // (например, в тестах только географии): это не ошибка сборки.
        foreach ($pricing['transports'] ?? [] as $transport => $params) {
            foreach ($params as $key => $value) {
                $container->setParameter(\sprintf('courier.pricing.transports.%s.%s', $transport, $key), $value);
            }

            // Аргументы — простые числа и массивы: контейнер остаётся сериализуемым,
            // а деньги и расписание строит сам объект параметров.
            $container->register('app.pricing.params.'.$transport, TransportParams::class)
                ->setArguments([
                    $params['max_weight_grams'],
                    $params['max_radius_km'],
                    $params['base_rate_minor'],
                    $params['rate_per_km_minor'],
                    $params['handling_minutes'],
                    $params['speed_km_h'],
                    $peakHours,
                    $timezone,
                    $params['kind_speeds'],
                    $params['peak_speed_km_h'],
                    $params['peak_surcharge'],
                    $params['parking_fee_minor'],
                ])
                // Тег нужен правилам подбора: «лучший ETA» и жёсткие фильтры
                // берут скорость, вес и радиус того же вида транспорта.
                ->addTag('app.pricing.params', ['index' => $transport])
                ->setPublic(false);
        }
    }
}
