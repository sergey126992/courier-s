<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Report;

use App\Application\Messaging\Message\BuildOrderReport;
use App\Application\Reporting\GetOrderReport;
use App\Application\Shared\Port\RateLimiter;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Report\OrderReportRequest;
use App\Infrastructure\Http\Response\Report\OrderReportResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

/**
 * Отчёт по заказам за период (ЧТЗ «Отчёты и производительность», 8.1–8.4).
 *
 * Отчёт административный: остальным ролям он не раскрывается и не
 * фильтруется под роль. Чтение не меняет состояние базы (FR-RPT-108).
 * Параметр `mode=async` ставит тяжёлый расчёт в очередь и отвечает сразу:
 * HTTP-запрос не ждёт агрегатов по большому периоду.
 */
#[Route('/api/v1/reports/orders', name: 'reports.orders', methods: ['GET'])]
final readonly class OrderReportController
{
    public function __construct(
        private GetOrderReport $getReport,
        private AuthorizationCheckerInterface $access,
        private RateLimiter $rateLimiter,
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        #[MapQueryString]
        OrderReportRequest $query = new OrderReportRequest(),
    ): JsonResponse {
        $this->rateLimiter->consume('reports_read', $user->getUserIdentifier());

        if (!$this->access->isGranted(Permission::REPORT_VIEW)) {
            throw new AccessDeniedException();
        }

        if ('async' === $query->mode) {
            $reportId = Uuid::v7()->toRfc4122();

            $this->bus->dispatch(new BuildOrderReport($reportId, $user->getUserIdentifier(), $query->from, $query->to));

            return new JsonResponse(
                ['data' => ['report_id' => $reportId, 'status' => 'queued']],
                Response::HTTP_ACCEPTED,
            );
        }

        return new JsonResponse(OrderReportResponse::of(($this->getReport)($query->from, $query->to)));
    }
}
