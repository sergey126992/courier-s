<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Courier;

use App\Application\Dispatch\Port\CourierShiftRepository;
use App\Domain\Dispatch\Exception\ShiftNotFound;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Response\Dispatch\ShiftResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Текущая смена курьера (ЧТЗ 8.1). Нет открытой смены — 404.
 */
#[Route('/api/v1/courier/shifts/current', name: 'api_courier_shift_current', methods: ['GET'])]
final readonly class CurrentShiftController
{
    public function __construct(
        private CourierShiftRepository $shifts,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    public function __invoke(#[CurrentUser] SecurityUserInterface $user): JsonResponse
    {
        if (!$this->access->isGranted(Permission::SHIFT_MANAGE)) {
            throw new AccessDeniedException();
        }

        $courierId = $user->getUserIdentifier();
        $shift = $this->shifts->findOpenByCourier($courierId) ?? throw ShiftNotFound::withId('current');

        return new JsonResponse(ShiftResponse::one($shift));
    }
}
