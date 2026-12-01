<?php

declare(strict_types=1);

namespace App\Infrastructure\Tracking;

use App\Application\Tracking\Port\TrackingLinkIssuer;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Подписанная публичная ссылка (FR-TRK-132, FR-TRK-135).
 *
 * Ссылка собирается на публичный маршрут JSON-трекинга и подписывается
 * `UriSigner`: подпись защищает код заказа и срок, поэтому истечение и подделка
 * отклоняются до обращения к данным. HTML-страница проверяет ту же подпись,
 * восстанавливая канонический адрес.
 */
final readonly class SignedTrackingLinkIssuer implements TrackingLinkIssuer
{
    public function __construct(
        private UriSigner $signer,
        private UrlGeneratorInterface $urls,
        private int $ttlHours,
    ) {
    }

    public function issue(string $trackingCode, \DateTimeImmutable $now): array
    {
        $expiresAt = $now->modify(\sprintf('+%d hours', $this->ttlHours));

        return [
            'url' => $this->signer->sign($this->canonicalUrl($trackingCode, $expiresAt->getTimestamp())),
            'expires_at' => $expiresAt,
        ];
    }

    public function verify(string $trackingCode, string $expires, string $hash): bool
    {
        return $this->signer->check($this->canonicalUrl($trackingCode, (int) $expires).'&_hash='.rawurlencode($hash));
    }

    /**
     * Канонический адрес подписи: публичный JSON-трекинг по коду и сроку.
     */
    private function canonicalUrl(string $trackingCode, int $expires): string
    {
        return $this->urls->generate(
            'api_tracking_public',
            ['code' => $trackingCode, 'expires' => $expires],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );
    }
}
