<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Order;

use App\Application\Dispatch\AssignCourier;
use App\Application\Dispatch\AssignCourierCommand;
use App\Application\Order\Port\OrderRepository;
use App\Domain\Identity\Role;
use App\Domain\Order\TransitionAuthor;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Dispatch\AssignCourierRequest;
use App\Infrastructure\Http\Response\Dispatch\AssignmentResponse;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Назначение курьера на заказ (FR-DSP-131…137, ЧТЗ 8.2).
 *
 * Диспетчер либо указывает курьера, либо доверяет подбор правилу. Проверки
 * одинаковы для обоих путей: ручное назначение не обходит фильтры.
 */
#[Route('/api/v1/orders/{order}/assign', name: 'api_order_assign', methods: ['POST'])]
final readonly class AssignOrderController
{
    public function __construct(
        private AssignCourier $assignCourier,
        private OrderRepository $orders,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    #[OA\Post(
        summary: 'Назначить курьера на заказ',
        description: 'Диспетчер назначает курьера вручную (`courier_id`) или доверяет выбор правилу (`strategy`: nearest, least_loaded, best_eta). Кандидатов отдаёт отдельная операция.',
        tags: ['Диспетчеризация'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'order', in: 'path', required: true, description: 'Идентификатор заказа', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: AssignCourierRequest::class),
                example: ['strategy' => 'nearest'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Назначение создано, заказ переведён в работу', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 403, description: 'Нет права назначения', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 404, description: 'Заказ не найден', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Нет доступного курьера или заказ в неподходящем статусе', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        string $order,
        #[MapRequestPayload] AssignCourierRequest $payload,
    ): JsonResponse {
        if (!$this->access->isGranted(Permission::ASSIGNMENT_UPDATE)) {
            throw new AccessDeniedException();
        }

        $assignment = ($this->assignCourier)(new AssignCourierCommand(
            $order,
            $payload->courier_id,
            $payload->strategy,
            new TransitionAuthor($user->getUserIdentifier(), $this->authorRole($user)),
        ));

        return new JsonResponse(AssignmentResponse::created($assignment, $this->orders->get($order)->status()));
    }

    /**
     * Роль автора перехода: берётся из токена, домен о ней не знает.
     */
    private function authorRole(SecurityUserInterface $user): Role
    {
        return $user instanceof UserRecord ? $user->role() : Role::Dispatcher;
    }
}
