<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Assignment;

use App\Application\Dispatch\Port\AssignmentRepository;
use App\Application\Order\Port\OrderRepository;
use App\Domain\Dispatch\Exception\AssignmentNotFound;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Response\Dispatch\AssignmentResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Карточка назначения: своё для курьера, любое для диспетчера (FR-DSP-145).
 *
 * Чужое назначение для курьера неотличимо от несуществующего — 404.
 */
#[Route('/api/v1/assignments/{assignment}', name: 'api_assignment_show', methods: ['GET'])]
final readonly class AssignmentController
{
    public function __construct(
        private AssignmentRepository $assignments,
        private OrderRepository $orders,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    public function __invoke(string $assignment): JsonResponse
    {
        $found = $this->assignments->findById($assignment);

        if (null === $found || !$this->access->isGranted(Permission::ASSIGNMENT_VIEW, $found)) {
            throw AssignmentNotFound::withId($assignment);
        }

        return new JsonResponse(AssignmentResponse::created($found, $this->orders->get($found->orderId())->status()));
    }
}
