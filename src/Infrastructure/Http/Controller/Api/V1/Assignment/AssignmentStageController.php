<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Assignment;

use App\Application\Dispatch\AdvanceAssignment;
use App\Application\Dispatch\Port\AssignmentRepository;
use App\Application\Order\Port\OrderRepository;
use App\Domain\Dispatch\AssignmentStage;
use App\Domain\Dispatch\Exception\AssignmentNotFound;
use App\Domain\Dispatch\FailureReason;
use App\Domain\Identity\Role;
use App\Domain\Order\TransitionAuthor;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Dispatch\FailAssignmentRequest;
use App\Infrastructure\Http\Response\Dispatch\AssignmentResponse;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Этапы назначения: принял → забрал → вручил или «не удалось» (FR-DSP-141…150).
 *
 * Контроллер только собирает команду: порядок этапов проверяет домен, права —
 * Voter, статус заказа меняется тем же Workflow, что и раньше.
 */
#[Route('/api/v1/assignments/{assignment}', name: 'api_assignment_stage_')]
final readonly class AssignmentStageController
{
    public function __construct(
        private AdvanceAssignment $advance,
        private AssignmentRepository $assignments,
        private OrderRepository $orders,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    #[OA\Post(
        summary: 'Курьер принял назначение',
        description: 'Переводит назначение в этап «принято». Порядок этапов проверяет домен, права — Voter; чужая назначение неотличимо от несуществующего (404).',
        tags: ['Диспетчеризация'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'assignment', in: 'path', required: true, description: 'Идентификатор назначения', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Этап принят', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 404, description: 'Назначение не найдено или чужое', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Недопустимый этап', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    #[Route('/accept', name: 'accept', methods: ['POST'])]
    public function accept(#[CurrentUser] SecurityUserInterface $user, string $assignment): JsonResponse
    {
        return $this->run(AssignmentStage::Accept, $user, $assignment);
    }

    #[OA\Post(
        summary: 'Курьер забрал посылку',
        description: 'Этап «забрано»: заказ переходит в доставку. Требует предыдущего этапа «принято».',
        tags: ['Диспетчеризация'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'assignment', in: 'path', required: true, description: 'Идентификатор назначения', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Этап принят', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 404, description: 'Назначение не найдено или чужое', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Недопустимый этап', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    #[Route('/pickup', name: 'pickup', methods: ['POST'])]
    public function pickup(#[CurrentUser] SecurityUserInterface $user, string $assignment): JsonResponse
    {
        return $this->run(AssignmentStage::PickUp, $user, $assignment);
    }

    #[OA\Post(
        summary: 'Курьер вручил заказ',
        description: 'Этап «вручено»: заказ доставлен. Требует предыдущего этапа «забрано».',
        tags: ['Диспетчеризация'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'assignment', in: 'path', required: true, description: 'Идентификатор назначения', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Этап принят', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 404, description: 'Назначение не найдено или чужое', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Недопустимый этап', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    #[Route('/deliver', name: 'deliver', methods: ['POST'])]
    public function deliver(#[CurrentUser] SecurityUserInterface $user, string $assignment): JsonResponse
    {
        return $this->run(AssignmentStage::Deliver, $user, $assignment);
    }

    #[OA\Post(
        summary: 'Курьер не смог выполнить назначение',
        description: 'Этап «не удалось»: причина обязательна (`reason`), комментарий не длиннее 500 символов. Причина отменяет назначение и фиксируется в истории статусов заказа.',
        tags: ['Диспетчеризация'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'assignment', in: 'path', required: true, description: 'Идентификатор назначения', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: FailAssignmentRequest::class),
                example: ['reason' => 'recipient_unavailable', 'comment' => 'Получатель не отвечает'],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Назначение завершено неудачей', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 404, description: 'Назначение не найдено или чужое', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Недопустимый этап', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    #[Route('/fail', name: 'fail', methods: ['POST'])]
    public function fail(
        #[CurrentUser] SecurityUserInterface $user,
        string $assignment,
        #[MapRequestPayload] FailAssignmentRequest $payload = new FailAssignmentRequest(),
    ): JsonResponse {
        return $this->run(
            AssignmentStage::Fail,
            $user,
            $assignment,
            null === $payload->reason ? null : FailureReason::from($payload->reason),
            $payload->comment,
        );
    }

    private function run(
        AssignmentStage $stage,
        SecurityUserInterface $user,
        string $assignmentId,
        ?FailureReason $reason = null,
        ?string $comment = null,
    ): JsonResponse {
        $assignment = $this->assignments->findById($assignmentId);

        if (null === $assignment || !$this->access->isGranted(Permission::ASSIGNMENT_STAGE_UPDATE, $assignment)) {
            throw AssignmentNotFound::withId($assignmentId);
        }

        $updated = ($this->advance)(
            $stage,
            $assignmentId,
            new TransitionAuthor($user->getUserIdentifier(), $this->authorRole($user)),
            $reason,
            $comment,
        );

        return new JsonResponse(AssignmentResponse::created($updated, $this->orders->get($updated->orderId())->status()));
    }

    /**
     * Роль автора перехода: берётся из токена, домен о ней не знает.
     */
    private function authorRole(SecurityUserInterface $user): Role
    {
        return $user instanceof UserRecord ? $user->role() : Role::Courier;
    }
}
