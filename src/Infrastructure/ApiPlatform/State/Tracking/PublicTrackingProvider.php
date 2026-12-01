<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\State\Tracking;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Shared\Port\RateLimiter;
use App\Application\Tracking\Port\PublicTrackingReader;
use App\Application\Tracking\Port\TrackingLinkIssuer;
use App\Application\Tracking\PublicTrackingView;
use App\Domain\Tracking\Exception\InvalidTrackingSignature;
use App\Infrastructure\ApiPlatform\Resource\Tracking\PublicTrackingResource;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Публичный трекинг по подписанной ссылке (FR-TRK-131…138).
 *
 * Порядок важен: сначала подпись и срок, затем лимит по адресу, и только
 * потом данные. Без подписи клиент не узнаёт, существует ли заказ.
 *
 * @implements ProviderInterface<PublicTrackingResource>
 */
final readonly class PublicTrackingProvider implements ProviderInterface
{
    public function __construct(
        private PublicTrackingReader $tracking,
        private TrackingLinkIssuer $links,
        private RateLimiter $rateLimiter,
        private RequestStack $requests,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PublicTrackingResource
    {
        $request = $this->requests->getCurrentRequest();
        $code = (string) ($uriVariables['code'] ?? '');
        $expires = (string) ($request?->query->get('expires') ?? '');
        $hash = (string) ($request?->query->get('_hash') ?? '');

        if (!$request instanceof Request || '' === $expires || !$this->links->verify($code, $expires, $hash)) {
            throw InvalidTrackingSignature::create();
        }

        $this->rateLimiter->consume('public_tracking', (string) $request->getClientIp());

        return self::toResource($this->tracking->byTrackingCode($code));
    }

    private static function toResource(PublicTrackingView $view): PublicTrackingResource
    {
        return new PublicTrackingResource(
            $view->status->value,
            $view->statusLabel,
            $view->etaMinutes,
            $view->etaAt,
            $view->district,
            $view->updatedAt,
        );
    }
}
