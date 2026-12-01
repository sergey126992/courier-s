<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Problem;

use App\Infrastructure\Http\RequestId\RequestIdContext;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Собирает ответ RFC 7807 в одном месте.
 *
 * Заголовок и текст берутся из переводов по коду ошибки: клиент получает
 * единый формат, а язык ответа зависит от локали запроса.
 */
final readonly class ProblemFactory
{
    private const string TYPE_BASE = 'https://courier-s.local/problems/';

    public function __construct(
        private RequestIdContext $requestIdContext,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $errors
     * @param array<string, string>      $headers
     */
    public function create(
        Request $request,
        int $status,
        string $code,
        array $errors = [],
        array $headers = [],
        ?string $detail = null,
    ): JsonResponse {
        $key = 'problem.'.strtolower($code);
        $title = $this->translate($key.'.title', self::defaultTitle($status));

        $body = [
            'type' => self::TYPE_BASE.strtolower(str_replace('_', '-', $code)),
            'title' => $title,
            'status' => $status,
            'detail' => $detail ?? $this->translate($key.'.detail', $title),
            'instance' => $request->getRequestUri(),
            'code' => $code,
            'request_id' => $this->requestId($request),
        ];

        if ([] !== $errors) {
            $body['errors'] = array_map($this->translateError(...), $errors);
        }

        $response = new JsonResponse($body, $status, ['Content-Type' => 'application/problem+json'] + $headers);
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);

        return $response;
    }

    public function requestId(Request $request): ?string
    {
        $requestId = $request->attributes->get('request_id') ?? $this->requestIdContext->get();

        return \is_string($requestId) ? $requestId : null;
    }

    /**
     * Текст ошибки задаётся ключом перевода; готовый текст возвращается как есть.
     *
     * @param array<string, mixed> $error
     *
     * @return array<string, mixed>
     */
    private function translateError(array $error): array
    {
        $message = $error['message'] ?? null;

        if (\is_string($message)) {
            $error['message'] = $this->translate($message, $message);
        }

        return $error;
    }

    private function translate(string $key, string $fallback): string
    {
        $translated = $this->translator->trans($key);

        return $translated === $key ? $fallback : $translated;
    }

    private static function defaultTitle(int $status): string
    {
        return $status >= 500 ? 'Error' : 'Request rejected';
    }
}
