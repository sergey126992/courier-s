<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Courier;

use App\Application\Dispatch\CloseShift;
use App\Application\Dispatch\Port\CourierShiftRepository;
use App\Domain\Dispatch\Exception\CourierShiftNotOpen;
use App\Domain\Dispatch\Exception\ShiftNotFound;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Response\Dispatch\ShiftResponse;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Закрытие смены курьером (FR-DSP-104, FR-DSP-106).
 *
 * Чужая смена неотличима от несуществующей — 404. Смена с активным
 * назначением не закрывается — 409 `SHIFT_HAS_ACTIVE_ASSIGNMENT`.
 */
#[Route('/api/v1/courier/shifts/{shift}/close', name: 'api_courier_shift_close', methods: ['POST'])]
final readonly class CloseShiftController
{
    public function __construct(
        private CourierShiftRepository $shifts,
        private CloseShift $closeShift,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    #[OA\Post(
        summary: 'Закрыть смену курьера',
        description: 'Закрывает свою смену. Чужая смена неотличима от несуществующей (404). Смена с активным назначением не закрывается (409 `SHIFT_HAS_ACTIVE_ASSIGNMENT`).',
        tags: ['Курьер'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'shift', in: 'path', required: true, description: 'Идентификатор смены', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Смена закрыта', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 404, description: 'Смена не найдена или чужая', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Смена уже закрыта или есть активное назначение', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(string $shift): JsonResponse
    {
        $found = $this->shifts->findById($shift);

        if (null === $found || !$this->access->isGranted(Permission::SHIFT_MANAGE, $found)) {
            throw ShiftNotFound::withId($shift);
        }

        if (!$found->isOpen()) {
            throw CourierShiftNotOpen::forShift($found->id());
        }

        $closed = ($this->closeShift)($found->courierId());

        return new JsonResponse(ShiftResponse::one($closed));
    }
}
