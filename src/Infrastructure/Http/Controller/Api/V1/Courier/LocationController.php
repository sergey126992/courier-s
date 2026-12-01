<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Courier;

use App\Application\Shared\Port\RateLimiter;
use App\Application\Tracking\UpdateCourierLocation;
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
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Heartbeat позиции курьера (FR-TRK-113, FR-TRK-114, ЧТЗ 8.4).
 *
 * Разрешён курьеру с открытой сменой независимо от назначения: обновляется
 * только последняя позиция, история геоточек не растёт.
 */
#[Route('/api/v1/courier/location', name: 'api_courier_location', methods: ['POST'])]
final readonly class LocationController
{
    public function __construct(
        private UpdateCourierLocation $updateLocation,
        private AuthorizationCheckerInterface $access,
        private RateLimiter $rateLimiter,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
    ) {
    }

    #[OA\Post(
        summary: 'Передать позицию курьера',
        description: 'Heartbeat текущей позиции: работает только при открытой смене, история геоточек не пишется. Частота ограничена.',
        tags: ['Курьер'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: PointRequest::class),
                example: ['latitude' => 55.7558, 'longitude' => 37.6173, 'recorded_at' => '2026-05-12T10:15:00+03:00'],
            ),
        ),
        responses: [
            new OA\Response(response: 202, description: 'Позиция принята', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 403, description: 'Нет права обновления позиции', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Смена не открыта', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 429, description: 'Слишком много запросов', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        #[MapRequestPayload] PointRequest $payload,
    ): JsonResponse {
        if (!$this->access->isGranted(Permission::COURIER_LOCATION_UPDATE)) {
            throw new AccessDeniedException();
        }

        $courierId = $user->getUserIdentifier();
        $this->rateLimiter->consume('courier_location', $courierId);

        \assert(null !== $payload->latitude && null !== $payload->longitude);

        $recordedAt = ($this->updateLocation)(
            $courierId,
            new Coordinates($payload->latitude, $payload->longitude),
            $this->recordedAt($payload),
        );

        return new JsonResponse(PointAcceptedResponse::accepted($recordedAt), Response::HTTP_ACCEPTED);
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
