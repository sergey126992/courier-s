<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Order;

use App\Application\Order\ListOrders;
use App\Application\Order\ListOrdersQuery;
use App\Application\Order\OrderCursor;
use App\Application\Order\OrderPage;
use App\Domain\Order\OrderStatus;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Order\ListOrdersRequest;
use App\Infrastructure\Http\Response\Order\OrderResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Список заказов отправителя или очередь диспетчера (ЧТЗ 8.3).
 *
 * Отправитель видит только свои заказы, диспетчер и администратор — все.
 * Пагинация курсорная: смещения нет, поэтому глубокая страница стоит столько же,
 * сколько первая (FR-ORD-132).
 */
#[Route('/api/v1/orders', name: 'api_order_list', methods: ['GET'])]
final readonly class ListOrdersController
{
    public function __construct(
        private ListOrders $listOrders,
        private AuthorizationCheckerInterface $access,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        Request $request,
        #[MapQueryString]
        ListOrdersRequest $query,
    ): JsonResponse {
        if (!$this->access->isGranted(Permission::ORDER_VIEW)) {
            throw new AccessDeniedException();
        }

        $senderId = $this->access->isGranted(Permission::ORDER_VIEW_ANY) ? null : $user->getUserIdentifier();

        $page = ($this->listOrders)(new ListOrdersQuery(
            $senderId,
            array_map(static fn (string $status): OrderStatus => OrderStatus::from($status), $query->status),
            self::moment($query->from),
            self::moment($query->to),
            OrderCursor::decode($query->cursor),
            (int) ($query->limit ?? 0),
            'prev' === $query->direction,
        ));

        return new JsonResponse(OrderResponse::page($page, [
            'next' => $this->link($request, $page, true),
            'prev' => $this->link($request, $page, false),
        ]));
    }

    /**
     * Ссылка на соседнюю страницу с сохранением фильтров.
     */
    private function link(Request $request, OrderPage $page, bool $forward): ?string
    {
        $cursor = $forward ? $page->next : $page->prev;

        if (null === $cursor) {
            return null;
        }

        $params = $request->query->all();
        $params['cursor'] = $cursor->encode();
        $params['direction'] = $forward ? 'next' : 'prev';

        return $this->urls->generate(
            'api_order_list',
            $params,
            UrlGeneratorInterface::ABSOLUTE_URL,
        );
    }

    private static function moment(?string $value): ?\DateTimeImmutable
    {
        return null === $value ? null : new \DateTimeImmutable($value);
    }
}
