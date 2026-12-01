<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Auth;

use App\Application\Identity\ConfirmEmail;
use App\Application\Identity\ReadProfile;
use App\Domain\Identity\Exception\InvalidSignature;
use App\Infrastructure\Mail\Identity\EmailVerificationMailer;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Подтверждение email по ссылке из письма.
 *
 * Ссылка защищена подписью и сроком действия. Повторное подтверждение
 * не считается ошибкой: пользователь мог открыть ссылку дважды.
 */
#[Route('/api/v1/auth/email/verify/{id}/{hash}', name: 'api_auth_email_verify', methods: ['GET', 'POST'])]
final readonly class VerifyEmailController
{
    public function __construct(
        private ConfirmEmail $confirmEmail,
        private ReadProfile $readProfile,
        private UriSigner $uriSigner,
    ) {
    }

    #[OA\Get(
        summary: 'Подтвердить почту по ссылке из письма',
        description: 'Ссылка защищена подписью и сроком действия. Повторное подтверждение не считается ошибкой: пользователь мог открыть ссылку дважды. POST поддерживается для писем, где ссылка не кликабельна.',
        tags: ['Аутентификация'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Идентификатор пользователя', schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'hash', in: 'path', required: true, description: 'Подпись адреса из письма', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'expires', in: 'query', required: false, description: 'Срок действия ссылки', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: '_hash', in: 'query', required: false, description: 'Подпись ссылки', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Почта подтверждена', content: new OA\JsonContent(properties: [new OA\Property(property: 'status', type: 'string', example: 'verified')])),
            new OA\Response(response: 403, description: 'Подпись недействительна или срок истёк', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    #[OA\Post(
        summary: 'Подтвердить почту по ссылке из письма (POST)',
        description: 'То же действие, что и GET: подпись проверяется до изменения состояния аккаунта.',
        tags: ['Аутентификация'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Идентификатор пользователя', schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'hash', in: 'path', required: true, description: 'Подпись адреса из письма', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'expires', in: 'query', required: false, description: 'Срок действия ссылки', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: '_hash', in: 'query', required: false, description: 'Подпись ссылки', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Почта подтверждена', content: new OA\JsonContent(properties: [new OA\Property(property: 'status', type: 'string', example: 'verified')])),
            new OA\Response(response: 403, description: 'Подпись недействительна или срок истёк', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(Request $request, string $id, string $hash): JsonResponse
    {
        if (!$this->uriSigner->checkRequest($request)) {
            throw InvalidSignature::create();
        }

        $profile = ($this->readProfile)($id);

        if (!hash_equals(EmailVerificationMailer::hashFor($profile->email), $hash)) {
            throw InvalidSignature::create();
        }

        ($this->confirmEmail)($id);

        return new JsonResponse(['status' => 'verified']);
    }
}
