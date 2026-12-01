<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Assignment;

use App\Application\Shared\Port\RateLimiter;
use App\Application\Tracking\RecordPoint;
use App\Domain\Dispatch\Exception\AssignmentNotFound;
use App\Domain\Geography\Coordinates;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Tracking\PointRequest;
use App\Infrastructure\Http\Response\Tracking\PointAcceptedResponse;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Приём геоточки по назначению (FR-TRK-101…108, ЧТЗ 8.4).
 *
 * Пишет только курьер своего назначения; чужое и несуществующее назначение
 * неотличимы — 404. Ответ 202: точка принята, пересчёт трекинга при чтении.
 */
#[Route('/api/v1/assignments/{assignment}/points', name: 'api_assignment_points', methods: ['POST'])]
final readonly class RecordPointController
{
    public function __construct(
        private RecordPoint $recordPoint,
        private AuthorizationCheckerInterface $access,
        private RateLimiter $rateLimiter,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
    ) {
    }

    #[OA\Post(
        summary: 'Добавить геоточку к назначению',
        description: 'Курьер отмечает точку маршрута. Лента только дополняется; точка другого назначения неотличима от несуществующей (404). Частота ограничена.',
        tags: ['Диспетчеризация'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'assignment', in: 'path', required: true, description: 'Идентификатор назначения', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: PointRequest::class),
                example: ['latitude' => 55.7558, 'longitude' => 37.6173, 'recorded_at' => '2026-05-12T10:15:00+03:00'],
            ),
        ),
        responses: [
            new OA\Response(response: 202, description: 'Точка принята', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 404, description: 'Назначение не найдено или чужое', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 429, description: 'Слишком много запросов', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        string $assignment,
        #[MapRequestPayload] PointRequest $payload,
    ): JsonResponse {
        $found = $this->recordPoint->assignment($assignment);

        if (!$this->access->isGranted(Permission::TRACKING_POINT_CREATE, $found)) {
            throw AssignmentNotFound::withId($assignment);
        }

        $this->rateLimiter->consume('tracking_points', $user->getUserIdentifier());

        $point = ($this->recordPoint)(
            $assignment,
            $this->coordinates($payload),
            $this->recordedAt($payload),
        );

        return new JsonResponse(PointAcceptedResponse::accepted($point->recordedAt()), Response::HTTP_ACCEPTED);
    }

    private function coordinates(PointRequest $payload): Coordinates
    {
        \assert(null !== $payload->latitude && null !== $payload->longitude);

        return new Coordinates($payload->latitude, $payload->longitude);
    }

    private function recordedAt(PointRequest $payload): ?\DateTimeImmutable
    {
        if (null === $payload->recorded_at) {
            return null;
        }

        $timezone = new \DateTimeZone($this->timezone);

        return (new \DateTimeImmutable($payload->recorded_at, $timezone))->setTimezone($timezone);
    }
}
