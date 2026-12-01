<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Pricing;

use App\Application\Identity\ReadProfile;
use App\Application\Pricing\EstimateDelivery;
use App\Application\Shared\Port\RateLimiter;
use App\Domain\Identity\Exception\EmailNotVerified;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\Parcel;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Pricing\EstimateRequest;
use App\Infrastructure\Http\Request\Pricing\MoneyPayload;
use App\Infrastructure\Http\Request\Pricing\ParcelPayload;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Предварительный расчёт стоимости и срока доставки (ЧТЗ, раздел 7).
 *
 * Контроллер только собирает проверенные значения и вызывает сценарий:
 * права проверяет Voter, ошибки формата — валидатор, расчёт — стратегии.
 * Ответ формируют нормализаторы, поэтому доменные объекты наружу не уходят.
 */
#[Route('/api/v1/estimates', name: 'api_estimate_create', methods: ['POST'])]
final readonly class EstimateController
{
    public function __construct(
        private EstimateDelivery $estimateDelivery,
        private ReadProfile $readProfile,
        private AuthorizationCheckerInterface $access,
        private RateLimiter $rateLimiter,
        private SerializerInterface $serializer,
        private ClockInterface $clock,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
    ) {
    }

    #[OA\Post(
        summary: 'Рассчитать цену и срок доставки',
        description: 'Предварительный расчёт без создания заказа: возвращает цену в минорных единицах, разбивку по строкам и прогноз в минутах. Ничего не записывает. Пределы веса и радиуса берутся из конфигурации `courier.pricing`.',
        tags: ['Расчёт'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: EstimateRequest::class),
                example: [
                    'transport' => 'car',
                    'distance_km' => 3.4,
                    'parcel' => ['weight_grams' => 1500, 'dimensions' => ['length' => 30, 'width' => 20, 'height' => 10]],
                    'declared_value' => ['amount' => 500000, 'currency' => 'RUB'],
                    'is_paid_parking' => true,
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Расчёт: транспорт, расстояние, срок, цена и разбивка',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'transport', type: 'string', example: 'car'),
                    new OA\Property(property: 'light_vehicle_kind', type: 'string', nullable: true),
                    new OA\Property(property: 'distance_km', type: 'number', example: 3.4),
                    new OA\Property(property: 'eta_minutes', type: 'integer', example: 22),
                    new OA\Property(property: 'price', type: 'object', properties: [
                        new OA\Property(property: 'amount', type: 'integer', example: 23400, description: 'Сумма в минорных единицах'),
                        new OA\Property(property: 'currency', type: 'string', example: 'RUB'),
                    ]),
                    new OA\Property(property: 'breakdown', type: 'array', items: new OA\Items(type: 'object', properties: [
                        new OA\Property(property: 'code', type: 'string', example: 'base'),
                        new OA\Property(property: 'label', type: 'string', example: 'Базовая ставка'),
                        new OA\Property(property: 'amount', type: 'integer', example: 14900),
                    ])),
                ]),
            ),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 403, description: 'Нет права расчёта или почта не подтверждена', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации, слишком тяжёлая посылка или адрес вне радиуса', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 429, description: 'Слишком много запросов', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 503, description: 'Провайдер расстояний недоступен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        #[MapRequestPayload] EstimateRequest $payload,
    ): JsonResponse {
        $userId = $user->getUserIdentifier();
        $profile = ($this->readProfile)($userId);

        if (!$this->access->isGranted(Permission::ESTIMATE_CREATE, $profile)) {
            throw new AccessDeniedException();
        }

        if (!$profile->emailVerified()) {
            throw EmailNotVerified::create();
        }

        $this->rateLimiter->consume('estimate', $userId);

        $quote = ($this->estimateDelivery)($this->buildInput($payload));
        // Русские названия строк разбивки отдаются как есть, без escape-последовательностей.
        $json = $this->serializer->serialize($quote, 'json', [JsonEncode::OPTIONS => \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES]);

        return JsonResponse::fromJsonString($json);
    }

    private function buildInput(EstimateRequest $payload): EstimateInput
    {
        $transport = TransportType::from($payload->transport);
        $kind = null === $payload->light_vehicle_kind ? null : LightTransportKind::from($payload->light_vehicle_kind);

        \assert(null !== $payload->distance_km);
        \assert($payload->parcel instanceof ParcelPayload);
        \assert(null !== $payload->parcel->dimensions);
        \assert(null !== $payload->parcel->weight_grams);

        $dimensions = $payload->parcel->dimensions;
        \assert(null !== $dimensions->length && null !== $dimensions->width && null !== $dimensions->height);

        $declaredValue = $this->money($payload->parcel->declared_value) ?? $this->money($payload->declared_value);

        return new EstimateInput(
            $transport,
            $kind,
            Distance::fromKilometers($payload->distance_km),
            new Parcel(
                $payload->parcel->weight_grams,
                $dimensions->length,
                $dimensions->width,
                $dimensions->height,
                $declaredValue,
            ),
            $this->requestedAt($payload),
            $payload->is_paid_parking,
        );
    }

    private function requestedAt(EstimateRequest $payload): \DateTimeImmutable
    {
        $timezone = new \DateTimeZone($this->timezone);

        if (null === $payload->requested_at) {
            return $this->clock->now()->setTimezone($timezone);
        }

        return (new \DateTimeImmutable($payload->requested_at, $timezone))->setTimezone($timezone);
    }

    private function money(?MoneyPayload $payload): ?Money
    {
        if (null === $payload || null === $payload->amount) {
            return null;
        }

        return Money::fromMinor($payload->amount, $payload->currency);
    }
}
