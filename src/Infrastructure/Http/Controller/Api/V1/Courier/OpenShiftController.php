<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Courier;

use App\Application\Dispatch\OpenShift;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Dispatch\OpenShiftRequest;
use App\Infrastructure\Http\Response\Dispatch\ShiftResponse;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Открытие смены курьером (FR-DSP-101…103).
 *
 * Контроллер только собирает команду: правило «одна открытая смена и без
 * пересечений» проверяет домен, право — Voter.
 */
#[Route('/api/v1/courier/shifts', name: 'api_courier_shift_open', methods: ['POST'])]
final readonly class OpenShiftController
{
    public function __construct(
        private OpenShift $openShift,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    #[OA\Post(
        summary: 'Открыть смену курьера',
        description: 'Открывает смену курьера. Пересечение по времени с другой сменой отклоняется (409 `COURIER_SHIFT_OVERLAP`).',
        tags: ['Курьер'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: OpenShiftRequest::class),
                example: ['zone' => 'center', 'started_at' => '2026-05-12T09:00:00+03:00'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Смена открыта', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 403, description: 'Роль не курьер', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Смена уже открыта или пересекается с другой', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        #[MapRequestPayload] OpenShiftRequest $payload,
    ): JsonResponse {
        if (!$this->access->isGranted(Permission::SHIFT_MANAGE)) {
            throw new AccessDeniedException();
        }

        $shift = ($this->openShift)(
            $user->getUserIdentifier(),
            $payload->zone,
            null === $payload->started_at ? null : new \DateTimeImmutable($payload->started_at),
        );

        $response = new JsonResponse(ShiftResponse::one($shift), Response::HTTP_CREATED);
        $response->headers->set('Location', '/api/v1/courier/shifts/'.$shift->id());

        return $response;
    }
}
