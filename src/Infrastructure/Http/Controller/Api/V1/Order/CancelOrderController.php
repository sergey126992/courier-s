<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Order;

use App\Application\Order\CancelOrder;
use App\Application\Order\Port\OrderRepository;
use App\Domain\Identity\Role;
use App\Domain\Order\Exception\OrderNotFound;
use App\Domain\Order\TransitionAuthor;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Response\Order\OrderResponse;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Отмена заказа до забора посылки (FR-ORD-124, FR-ORD-128).
 *
 * Отправитель отменяет только свой заказ; диспетчер — любой. Чужой заказ
 * неотличим от несуществующего: ответ тот же 404 (FR-ORD-135).
 */
#[Route('/api/v1/orders/{id}/cancel', name: 'api_order_cancel', methods: ['POST'])]
final readonly class CancelOrderController
{
    public function __construct(
        private OrderRepository $orders,
        private CancelOrder $cancelOrder,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    #[OA\Post(
        summary: 'Отменить заказ до забора',
        description: 'Отправитель отменяет только свой заказ, диспетчер и администратор — любой. Чужой заказ неотличим от несуществующего: ответ тот же 404. После забора отмена запрещена (409 `ORDER_STATUS_TRANSITION_NOT_ALLOWED`).',
        tags: ['Заказы'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Идентификатор заказа', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Заказ отменён',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'data', type: 'object', properties: [
                        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                        new OA\Property(property: 'number', type: 'string'),
                        new OA\Property(property: 'status', type: 'string', example: 'cancelled'),
                        new OA\Property(property: 'cancelled_at', type: 'string', format: 'date-time'),
                    ]),
                ]),
            ),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 404, description: 'Заказ не найден или чужой', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Отмена после забора запрещена', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(#[CurrentUser] SecurityUserInterface $user, string $id): JsonResponse
    {
        $order = $this->orders->findById($id) ?? throw OrderNotFound::withId($id);

        if (!$this->access->isGranted(Permission::ORDER_CANCEL, $order)) {
            // Чужой заказ не должен отличаться от несуществующего.
            throw OrderNotFound::withId($id);
        }

        $cancelled = ($this->cancelOrder)($id, new TransitionAuthor($user->getUserIdentifier(), $this->authorRole($user)));

        return new JsonResponse(OrderResponse::cancelled($cancelled));
    }

    /**
     * Роль автора перехода: берётся из токена, домен о ней не знает.
     */
    private function authorRole(SecurityUserInterface $user): Role
    {
        return $user instanceof UserRecord ? $user->role() : Role::Sender;
    }
}
