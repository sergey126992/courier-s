<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Auth;

use App\Application\Identity\ResendEmailVerification;
use App\Application\Shared\Port\RateLimiter;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Повторная отправка письма с подтверждением: 202 без подробностей.
 *
 * Частота ограничена, чтобы адрес нельзя было использовать для рассылки.
 */
#[Route('/api/v1/auth/email/resend', name: 'api_auth_email_resend', methods: ['POST'])]
final readonly class ResendVerificationController
{
    public function __construct(
        private ResendEmailVerification $resendEmailVerification,
        private RateLimiter $rateLimiter,
    ) {
    }

    #[OA\Post(
        summary: 'Повторно отправить письмо подтверждения',
        description: 'Ставит письмо подтверждения в очередь. Ответ 202 без подробностей; частота ограничена, чтобы адрес нельзя было использовать для рассылки.',
        tags: ['Аутентификация'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 202, description: 'Письмо поставлено в очередь', content: new OA\JsonContent(properties: [new OA\Property(property: 'status', type: 'string', example: 'queued')])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 429, description: 'Слишком много запросов', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(Request $request, #[CurrentUser] SecurityUserInterface $user): JsonResponse
    {
        $this->rateLimiter->consume('email_resend', $request->getClientIp() ?? 'unknown');

        ($this->resendEmailVerification)($user->getUserIdentifier());

        return new JsonResponse(['status' => 'queued'], Response::HTTP_ACCEPTED);
    }
}
