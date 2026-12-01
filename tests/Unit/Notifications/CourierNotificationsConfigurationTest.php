<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications;

use App\DependencyInjection\CourierExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Конфигурация сервиса оповещений (пункт 36 плана).
 *
 * Имена обмена, очередей и домены маршрутизации приходят из `courier.notifications`,
 * а реализация шины выбирается флагом `enabled`. В коде литералов этих имён нет.
 */
final class CourierNotificationsConfigurationTest extends TestCase
{
    #[Test]
    public function itRegistersDefaultsFromConfiguration(): void
    {
        $container = $this->compile([]);

        self::assertSame('events', $container->getParameter('courier.notifications.exchange'));
        self::assertSame('events.dlx', $container->getParameter('courier.notifications.dlx_exchange'));
        self::assertSame('events.orders', $container->getParameter('courier.notifications.streams.orders'));
        self::assertSame('events.contacts', $container->getParameter('courier.notifications.streams.contacts'));
        self::assertSame(
            'order=orders,courier=orders,user=contacts,notification=notifications',
            $container->getParameter('courier.notifications.routing'),
        );
        self::assertSame('/app/contracts/notifications', $container->getParameter('courier.notifications.contracts_path'));
        self::assertSame('events', $container->getParameter('courier.notifications.outcomes.exchange'));
        self::assertSame('events.notifications.notifier', $container->getParameter('courier.notifications.outcomes.queue'));
        self::assertSame('notifications.#', $container->getParameter('courier.notifications.outcomes.binding'));
        self::assertSame(1, $container->getParameter('courier.notifications.outcomes.prefetch'));
    }

    #[Test]
    public function itAcceptsTopologyNamesFromConfiguration(): void
    {
        $container = $this->compile([
            'enabled' => true,
            'exchange' => 'courier_s.events',
            'dlq_queue' => 'courier_s.notifications.dlq',
            'streams' => ['orders' => 'courier_s.events.orders'],
            'routing' => 'order=orders,user=contacts',
            'publish_timeout' => 5.0,
            'reconnect_attempts' => 2,
            'reconnect_delay_ms' => 100,
            'api' => ['base_url' => 'http://notifier-api:8082', 'token' => 'local-service-token'],
            'outcomes' => [
                'exchange' => 'courier_s.events',
                'queue' => 'courier_s.events.notifications.courier_s',
                'binding' => 'notifications.#',
            ],
        ]);

        self::assertSame('courier_s.events', $container->getParameter('courier.notifications.exchange'));
        self::assertSame('courier_s.notifications.dlq', $container->getParameter('courier.notifications.dlq_queue'));
        self::assertSame('courier_s.events.orders', $container->getParameter('courier.notifications.streams.orders'));
        self::assertSame('local-service-token', $container->getParameter('courier.notifications.api.token'));
        self::assertSame('http://notifier-api:8082', $container->getParameter('courier.notifications.api.base_url'));
        self::assertSame('courier_s.events', $container->getParameter('courier.notifications.outcomes.exchange'));
        self::assertSame('courier_s.events.notifications.courier_s', $container->getParameter('courier.notifications.outcomes.queue'));
    }

    #[Test]
    public function itRejectsNonBooleanEnabledFlag(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['enabled' => 'maybe']);
    }

    #[Test]
    public function itRejectsZeroPublishTimeout(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['publish_timeout' => 0.0]);
    }

    #[Test]
    public function itRejectsEmptyExchange(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['exchange' => '']);
    }

    #[Test]
    public function itRejectsNegativeReconnectDelay(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile(['reconnect_delay_ms' => -1]);
    }

    #[Test]
    public function amqpCodeHasNoTopologyNameLiterals(): void
    {
        $directory = __DIR__.'/../../../src/Infrastructure/Notifications/Amqp';

        foreach (glob($directory.'/*.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);

            foreach (['courier_s.', 'events.orders', 'events.contacts', 'notifications.dlq'] as $literal) {
                self::assertStringNotContainsString(
                    $literal,
                    $source,
                    \sprintf('Имя топологии "%s" должно приходить из конфигурации, а не из %s.', $literal, basename($file)),
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $notifications
     */
    private function compile(array $notifications): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new CourierExtension());
        $container->loadFromExtension('courier', ['notifications' => $notifications]);
        $container->compile();

        return $container;
    }
}
