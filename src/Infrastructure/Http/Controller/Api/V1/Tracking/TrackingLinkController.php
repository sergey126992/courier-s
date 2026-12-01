<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Tracking;

use App\Application\Order\Port\OrderRepository;
use App\Application\Shared\Port\Clock;
use App\Application\Tracking\Port\TrackingLinkIssuer;
use App\Domain\Order\Exception\OrderNotFound;
use App\Domain\Security\Permission;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Выдача публичной ссылки на трекинг (FR-TRK-131…133).
 *
 * Ссылка создаётся владельцу заказа и диспетчеру; повторный запрос создаёт
 * новую ссылку с новым сроком.
 */
#[Route('/api/v1/orders/{order}/tracking-link', name: 'api_order_tracking_link', methods: ['GET'])]
final readonly class TrackingLinkController
{
    public function __construct(
        private OrderRepository $orders,
        private TrackingLinkIssuer $links,
        private AuthorizationCheckerInterface $access,
        private Clock $clock,
    ) {
    }

    public function __invoke(string $order): JsonResponse
    {
        $found = $this->orders->findById($order);

        if (null === $found || !$this->access->isGranted(Permission::ORDER_VIEW, $found)) {
            throw OrderNotFound::withId($order);
        }

        $link = $this->links->issue($found->trackingCode()->value(), $this->clock->now());

        return new JsonResponse([
            'data' => [
                'url' => $link['url'],
                'expires_at' => $link['expires_at']->format(\DATE_ATOM),
            ],
        ]);
    }
}
