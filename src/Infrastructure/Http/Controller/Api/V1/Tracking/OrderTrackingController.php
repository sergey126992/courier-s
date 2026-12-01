<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Tracking;

use App\Application\Order\Port\OrderRepository;
use App\Application\Tracking\ReadOrderTracking;
use App\Domain\Order\Exception\OrderNotFound;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Response\Tracking\OrderTrackingResponse;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Трекинг заказа для владельца и диспетчера (FR-TRK-121…128, ЧТЗ 8.5).
 *
 * Чужой заказ неотличим от несуществующего: одинаковый 404.
 */
#[Route('/api/v1/orders/{order}/tracking', name: 'api_order_tracking', methods: ['GET'])]
final readonly class OrderTrackingController
{
    public function __construct(
        private OrderRepository $orders,
        private ReadOrderTracking $readTracking,
        private AuthorizationCheckerInterface $access,
        #[Autowire('%courier.orders.list.default_limit%')]
        private int $defaultLimit,
    ) {
    }

    public function __invoke(
        string $order,
        #[MapQueryString] \App\Infrastructure\Http\Request\Dispatch\AssignmentListQuery $query = new \App\Infrastructure\Http\Request\Dispatch\AssignmentListQuery(),
    ): JsonResponse {
        $found = $this->orders->findById($order);

        if (null === $found || !$this->access->isGranted(Permission::ORDER_VIEW, $found)) {
            throw OrderNotFound::withId($order);
        }

        $view = ($this->readTracking)($order, $query->cursor, $query->limit ?? $this->defaultLimit);

        return new JsonResponse(OrderTrackingResponse::one($view, [
            'next' => null === $view->nextCursor ? null : '/api/v1/orders/'.$order.'/tracking?cursor='.rawurlencode($view->nextCursor),
            'prev' => null,
        ]));
    }
}
