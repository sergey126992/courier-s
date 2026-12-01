<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Tracking;

use App\Application\Shared\Port\RateLimiter;
use App\Application\Tracking\Port\PublicTrackingReader;
use App\Application\Tracking\Port\TrackingLinkIssuer;
use App\Domain\Tracking\Exception\InvalidTrackingSignature;
use App\Infrastructure\Http\Response\Tracking\PublicTrackingResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Публичный трекинг по подписанной ссылке (FR-TRK-131…138, ЧТЗ 8.6).
 *
 * Порядок важен: сначала подпись и срок, затем лимит по адресу, и только
 * потом данные. Ссылка не раскрывает, существует ли заказ, если подпись
 * подделана. Ответ ограничен белым списком полей.
 */
#[Route('/api/v1/tracking/{code}', name: 'api_tracking_public', methods: ['GET'])]
final readonly class PublicTrackingController
{
    public function __construct(
        private PublicTrackingReader $tracking,
        private TrackingLinkIssuer $links,
        private RateLimiter $rateLimiter,
    ) {
    }

    public function __invoke(string $code, Request $request): JsonResponse
    {
        $expires = (string) $request->query->get('expires', '');
        $hash = (string) $request->query->get('_hash', '');

        if ('' === $expires || !$this->links->verify($code, $expires, $hash)) {
            throw InvalidTrackingSignature::create();
        }

        $this->rateLimiter->consume('public_tracking', (string) $request->getClientIp());

        return new JsonResponse(PublicTrackingResponse::one($this->tracking->byTrackingCode($code)));
    }
}
