<?php

declare(strict_types=1);

namespace App\Tests\Integration\Ui;

use App\Presentation\Twig\Component\AddressAutocomplete;
use App\Presentation\Twig\Component\NotificationPreferences;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Действия живых компонентов (пункты 31 и 37 плана).
 *
 * Проверяется, что компонент не решает правил сам: настройки уведомлений
 * читает сервис, а без ответа сервиса экран остаётся читаемым.
 */
final class LiveComponentsTest extends KernelTestCase
{
    #[Test]
    public function itReportsUnavailableNotificationServiceWithoutRenderingMatrix(): void
    {
        self::bootKernel();

        $component = self::getContainer()->get(NotificationPreferences::class);
        self::assertInstanceOf(NotificationPreferences::class, $component);

        $component->mount();

        self::assertFalse($component->available, 'Без пользователя и ответа сервиса форма не рендерится');
        self::assertSame([], $component->rows, 'Матрица не вычисляется локально');
        self::assertNotNull($component->errorKey, 'Пользователю показывается понятное сообщение');
    }

    #[Test]
    public function itReportsUnavailableAddressDirectory(): void
    {
        self::bootKernel();

        $component = self::getContainer()->get(AddressAutocomplete::class);
        self::assertInstanceOf(AddressAutocomplete::class, $component);
        $component->mount();

        self::assertFalse($component->available, 'Заглушка справочника обязана сообщать о недоступности');

        $component->query = 'Tverskaya';
        $component->search();

        self::assertSame([], $component->suggestions);
    }
}
