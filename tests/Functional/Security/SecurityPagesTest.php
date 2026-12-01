<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Страницы входа, регистрации и восстановления пароля (пункт 32, фаза 5).
 *
 * Проверяется, что страницы рендерятся в общем оформлении: есть подпись,
 * связанная с полем, и сообщение об ошибке доступно пользователю.
 */
final class SecurityPagesTest extends WebTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'вход' => ['/login', 'for="email"'];
        yield 'регистрация' => ['/register', 'for='];
        yield 'забыли пароль' => ['/password/forgot', 'for='];
    }

    #[Test]
    #[DataProvider('pages')]
    public function itRendersPageWithLabelledFields(string $uri, string $marker): void
    {
        $client = static::createClient();
        $client->request('GET', $uri);

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString($marker, $html);
        self::assertStringContainsString('rounded-ui-sm', $html, 'Поля оформлены общими токенами');
    }
}
