<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Order;

use App\Application\Dispatch\ReassignCommand;
use App\Application\Dispatch\ReassignOrder;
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
 * Переназначение курьера после неудачной попытки (FR-DSP-138, ЧТЗ 8.2).
 *
 * Заказ возвращается в «создан» и получает нового курьера: прежняя попытка
 * остаётся в истории, а не перезаписывается.
 */
#[Route('/api/v1/orders/{order}/reassign', name: 'api_order_reassign', methods: ['POST'])]
final readonly class ReassignOrderController
{
    public function __construct(
        private ReassignOrder $reassignOrder,
        private OrderRepository $orders,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    #[OA\Post(
        summary: 'Перераспределить заказ другому курьеру',
        description: 'Снимает текущее назначение и создаёт новое. Выбор курьера или правила — как при назначении.',
        tags: ['Диспетчеризация'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'order', in: 'path', required: true, description: 'Идентификатор заказа', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: AssignCourierRequest::class),
                example: ['courier_id' => '0192f0c1-7a2b-7c3d-8e4f-5a6b7c8d9e0f'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Назначение перераспределено', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 403, description: 'Нет права назначения', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 404, description: 'Заказ не найден', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Нет активного назначения или курьер недоступен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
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

        $assignment = ($this->reassignOrder)(new ReassignCommand(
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
