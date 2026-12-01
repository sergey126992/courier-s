<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Order;

use App\Application\Dispatch\FindCouriers;
use App\Application\Order\Port\OrderRepository;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Dispatch\CandidateQuery;
use App\Infrastructure\Http\Response\Dispatch\CourierCandidateResponse;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Кандидаты на заказ для диспетчера (FR-DSP-117, ЧТЗ 8.2).
 *
 * Список строится тем же правилом, что и автоматическое назначение:
 * диспетчер видит ровно тот порядок, в котором выберет приложение.
 */
#[Route('/api/v1/orders/{order}/candidates', name: 'api_order_candidates', methods: ['GET'])]
final readonly class OrderCandidatesController
{
    public function __construct(
        private OrderRepository $orders,
        private FindCouriers $findCouriers,
        private AuthorizationCheckerInterface $access,
        #[Autowire('%courier.dispatch.candidates_limit%')]
        private int $candidatesLimit,
    ) {
    }

    public function __invoke(string $order, #[MapQueryString] CandidateQuery $query = new CandidateQuery()): JsonResponse
    {
        if (!$this->access->isGranted(Permission::ASSIGNMENT_UPDATE)) {
            throw new AccessDeniedException();
        }

        $selection = ($this->findCouriers)($this->orders->get($order), $query->strategy);

        return new JsonResponse(CourierCandidateResponse::list($selection, $this->candidatesLimit));
    }
}
