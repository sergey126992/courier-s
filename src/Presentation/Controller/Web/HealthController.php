<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web;

use App\Application\Health\HealthCheck;
use App\Application\Health\HealthReport;
use App\Application\Health\HealthStatus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Состояние сервиса: без входа, без данных, без сессии и CSRF.
 */
#[Route('/health', name: 'health_check', methods: ['GET'])]
final readonly class HealthController
{
    public function __construct(
        private HealthCheck $healthCheck,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $report = $this->healthCheck->check();
        $checks = [];

        foreach ($report->checks as $check) {
            $item = ['status' => $check->status->value];

            if (null !== $check->detail) {
                $item['detail'] = $check->detail;
            }

            $checks[$check->name] = $item;
        }

        $body = [
            'status' => $report->status->value,
            'checks' => $checks,
            'request_id' => $request->attributes->get('request_id'),
            'checked_at' => $this->formatCheckedAt($report),
        ];

        $statusCode = HealthStatus::Fail === $report->status ? 503 : 200;

        $response = new JsonResponse($body, $statusCode, ['Cache-Control' => 'no-store']);
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);

        return $response;
    }

    private function formatCheckedAt(HealthReport $report): string
    {
        return $report->checkedAt
            ->setTimezone(new \DateTimeZone($this->timezone))
            ->format(\DateTimeInterface::ATOM);
    }
}
