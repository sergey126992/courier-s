<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Problem;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Начало авторизации для API: вместо редиректа на форму входа — ответ RFC 7807.
 */
final readonly class ProblemAuthenticationEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(
        private ProblemFactory $problems,
    ) {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->problems->create($request, Response::HTTP_UNAUTHORIZED, 'UNAUTHORIZED');
    }
}
