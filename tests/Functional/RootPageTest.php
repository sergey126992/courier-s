<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Функциональный smoke-тест: ядро поднимается, nginx-маршрутов ещё нет,
 * поэтому корневой адрес отвечает 404, а не 500.
 */
final class RootPageTest extends WebTestCase
{
    #[Test]
    public function rootPageReturnsNotFoundUntilRoutesAppear(): void
    {
        $client = self::createClient();

        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(404);
    }
}
