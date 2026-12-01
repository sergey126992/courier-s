<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Auth;

use App\Application\Identity\LogoutUser;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Выход: токен попадает в список отозванных до истечения срока.
 */
#[Route('/api/v1/auth/logout', name: 'api_auth_logout', methods: ['POST'])]
final readonly class LogoutController
{
    public function __construct(
        private LogoutUser $logoutUser,
    ) {
    }

    #[OA\Post(
        summary: 'Выйти и отозвать токен',
        description: 'Текущий токен попадает в список отозванных и не действует до истечения своего срока.',
        tags: ['Аутентификация'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 204, description: 'Токен отозван'),
            new OA\Response(response: 401, description: 'Токен отсутствует или недействителен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(Request $request): Response
    {
        $jti = $request->attributes->get('jwt_jti');
        $expiresAt = $request->attributes->get('jwt_exp');

        if (!\is_string($jti) || '' === $jti || !\is_int($expiresAt)) {
            throw new AuthenticationException('Токен не содержит обязательных полей.');
        }

        ($this->logoutUser)($jti, $expiresAt);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
