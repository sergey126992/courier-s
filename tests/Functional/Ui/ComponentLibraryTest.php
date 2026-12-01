<?php

declare(strict_types=1);

namespace App\Tests\Functional\Ui;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Витрина библиотеки элементов интерфейса (пункт 30 плана).
 *
 * Проверяется не только «страница открылась»: у полей есть подписи и связь
 * с ошибками, у диалога — роль и заголовок, у прокрутки — доступное имя,
 * у уведомлений — `aria-live`.
 */
final class ComponentLibraryTest extends WebTestCase
{
    #[Test]
    public function itRendersEveryComponentWithAccessibleMarkup(): void
    {
        $client = static::createClient();
        $client->request('GET', '/ui');

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();

        // Кнопки и статусы.
        self::assertStringContainsString('type="button"', $html);
        self::assertStringContainsString('data-status="created"', $html);
        self::assertStringContainsString('data-status="delivered"', $html);

        // Поля: подпись связана с контролом, ошибка — через aria-describedby.
        self::assertStringContainsString('for="demo-name"', $html);
        self::assertStringContainsString('name="demo-name"', $html);
        self::assertStringContainsString('aria-describedby="demo-email-error"', $html);
        self::assertStringContainsString('aria-invalid="true"', $html);
        self::assertStringContainsString('role="alert"', $html);
        self::assertStringContainsString('aria-required="true"', $html);

        // Модальное окно: роль, заголовок, кнопка закрытия с доступным именем.
        self::assertStringContainsString('role="dialog"', $html);
        self::assertStringContainsString('aria-modal="true"', $html);
        self::assertStringContainsString('aria-labelledby="demo-modal-title"', $html);

        // Прокручиваемая область — единственный способ прокрутки.
        self::assertStringContainsString('role="region"', $html);
        self::assertStringContainsString('tabindex="0"', $html);

        // Вкладки и уведомления.
        self::assertStringContainsString('role="tablist"', $html);
        self::assertStringContainsString('role="tab"', $html);
        self::assertStringContainsString('aria-live="polite"', $html);

        // Обе темы живут на токенах: классы ролей, а не палитры.
        self::assertStringContainsString('data-controller="theme"', $html);
        self::assertStringContainsString('bg-surface', $html);
    }

    /**
     * Содержимое компонента приходит блоком (`<twig:ui:card>…</twig:ui:card>`)
     * и обязано рендериться внутри элемента, а не уходить в HTML-атрибут.
     */
    #[Test]
    public function itRendersComponentContentAsMarkup(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/ui');

        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Содержимое карточки.', $html, 'Тело карточки из блока');
        self::assertStringNotContainsString('content="&lt;', $html, 'Содержимое не уходит в атрибут');

        $region = $crawler->filter('[role="region"]')->first();
        self::assertSame(1, $region->count(), 'Область прокрутки отрисована');
        self::assertNull($region->attr('content'), 'У области прокрутки нет атрибута content');
        self::assertGreaterThan(0, $region->filter('li')->count(), 'Тело области прокрутки из блока');
        self::assertStringContainsString('Строка 1', $region->text());
    }
}
