<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Assignment;

use App\Application\Dispatch\Port\AssignmentListReader;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Dispatch\AssignmentListQuery;
use App\Infrastructure\Http\Response\Dispatch\AssignmentListResponse;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Свои назначения курьера: активное первым, затем история (FR-DSP-146).
 *
 * Keyset-пагинация по `(assigned_at, id)`: без OFFSET, страницы не
 * пересекаются. Чужие назначения в список не попадают по построению запроса.
 */
#[Route('/api/v1/assignments', name: 'api_assignment_list', methods: ['GET'])]
final readonly class AssignmentListController
{
    public function __construct(
        private AssignmentListReader $reader,
        private AuthorizationCheckerInterface $access,
        #[Autowire('%courier.orders.list.default_limit%')]
        private int $defaultLimit,
    ) {
    }

    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        #[MapQueryString] AssignmentListQuery $query = new AssignmentListQuery(),
    ): JsonResponse {
        if (!$this->access->isGranted(Permission::ASSIGNMENT_VIEW)) {
            throw new AccessDeniedException();
        }

        $page = $this->reader->pageForCourier(
            $user->getUserIdentifier(),
            $query->cursor,
            $query->limit ?? $this->defaultLimit,
        );

        return new JsonResponse(AssignmentListResponse::page($page, [
            'next' => null === $page->nextCursor ? null : '/api/v1/assignments?cursor='.rawurlencode($page->nextCursor),
            'prev' => null,
        ]));
    }
}
