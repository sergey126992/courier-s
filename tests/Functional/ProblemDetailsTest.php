<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Ошибки отдаются в едином формате RFC 7807 с машиночитаемым кодом.
 */
final class ProblemDetailsTest extends WebTestCase
{
    #[Test]
    public function unknownRouteReturnsProblemDetails(): void
    {
        $client = static::createClient();
        $client->request('GET', '/nope');

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');

        $content = (string) $client->getResponse()->getContent();
        $body = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($body);
        self::assertSame('ROUTE_NOT_FOUND', $body['code']);
        self::assertSame(404, $body['status']);
        self::assertSame('/nope', $body['instance']);
        self::assertStringStartsWith('https://courier-s.local/problems/', $body['type']);
        self::assertNotEmpty($body['title']);
        self::assertNotEmpty($body['detail']);
        self::assertNotEmpty($body['request_id']);

        self::assertSame($body['request_id'], $client->getResponse()->headers->get('X-Request-Id'));
    }

    #[Test]
    public function wrongMethodReturnsProblemDetails(): void
    {
        $client = static::createClient();
        $client->request('POST', '/health');

        self::assertResponseStatusCodeSame(405);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');

        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($body);
        self::assertSame('METHOD_NOT_ALLOWED', $body['code']);
        self::assertSame(405, $body['status']);
    }
}
