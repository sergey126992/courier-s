<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Application\Identity\ReadProfile;
use App\Tests\Support\IdentityScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\UriSigner;

/**
 * Подтверждение email по подписанной ссылке.
 */
final class EmailVerificationTest extends WebTestCase
{
    use IdentityScenarioTrait;

    #[Test]
    public function itMarksEmailAsVerified(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('verify@example.com');
        self::assertFalse($this->isVerified($userId));

        $client->request('GET', $this->verificationLink($userId, 'verify@example.com'));

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['status' => 'verified'], $this->decode($client));
        self::assertTrue($this->isVerified($userId));
    }

    #[Test]
    public function itKeepsConfirmationIdempotent(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('twice@example.com');
        $link = $this->verificationLink($userId, 'twice@example.com');

        $client->request('GET', $link);
        self::assertResponseStatusCodeSame(200);

        $client->request('GET', $link);
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->isVerified($userId));
    }

    #[Test]
    public function itRejectsForgedSignature(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('forged@example.com');
        $link = $this->verificationLink($userId, 'forged@example.com');

        $client->request('GET', str_replace('_hash=', '_hash=forged', $link));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);
        self::assertFalse($this->isVerified($userId));
    }

    #[Test]
    public function itRejectsExpiredSignature(): void
    {
        $client = static::createClient();
        $userId = $this->registerUser('expired@example.com');
        $unsignedLink = $this->unsignedVerificationLink($userId, 'expired@example.com');

        $uriSigner = self::getContainer()->get(UriSigner::class);
        self::assertInstanceOf(UriSigner::class, $uriSigner);

        // Подпись верна, но срок действия уже истёк.
        $expiredLink = $uriSigner->sign($unsignedLink, new \DateTimeImmutable('-1 hour'));

        $client->request('GET', $expiredLink);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('INVALID_SIGNATURE', $this->decode($client)['code']);
        self::assertFalse($this->isVerified($userId));
    }

    #[Test]
    public function itRejectsLinkForUnknownUser(): void
    {
        $client = static::createClient();
        $link = $this->verificationLink('01a20000-0000-7000-8000-000000000000', 'ghost@example.com');

        $client->request('GET', $link);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('USER_NOT_FOUND', $this->decode($client)['code']);
    }

    private function isVerified(string $userId): bool
    {
        /** @var ReadProfile $readProfile */
        $readProfile = self::getContainer()->get(ReadProfile::class);

        return $readProfile($userId)->emailVerified;
    }
}
