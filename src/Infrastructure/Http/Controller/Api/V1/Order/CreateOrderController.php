<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Order;

use App\Application\Identity\ReadProfile;
use App\Application\Order\CreateOrder;
use App\Application\Order\CreateOrderCommand;
use App\Application\Shared\Port\RateLimiter;
use App\Domain\Geography\Address;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\Exception\EmailNotVerified;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Pricing\Parcel;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Order\AddressRequest;
use App\Infrastructure\Http\Request\Order\CreateOrderRequest;
use App\Infrastructure\Http\Request\Pricing\ParcelPayload;
use App\Infrastructure\Http\Response\Order\OrderResponse;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;

/**
 * Создание заказа отправителем (ЧТЗ 8.2).
 *
 * Контроллер только собирает доменную команду: права проверяет Voter,
 * формат — валидатор, идемпотентность — промежуточный слой, а операцию
 * выполняет сценарий. Зону и цену определяет сервер.
 */
#[Route('/api/v1/orders', name: 'api_order_create', methods: ['POST'])]
final readonly class CreateOrderController
{
    public function __construct(
        private CreateOrder $createOrder,
        private ReadProfile $readProfile,
        private AuthorizationCheckerInterface $access,
        private RateLimiter $rateLimiter,

        private ClockInterface $clock,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
    ) {
    }

    #[OA\Post(
        summary: 'Создать заказ',
        description: 'Создаёт заказ отправителя. Заголовок `Idempotency-Key` обязателен: повтор с тем же ключом и телом возвращает сохранённый ответ и тот же код, второй заказ не создаётся; с другим телом — 422 `IDEMPOTENCY_KEY_CONFLICT`. Зону и цену определяет сервер по адресам. Частота ограничена.',
        tags: ['Заказы'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'Idempotency-Key',
                in: 'header',
                required: true,
                description: 'Ключ идемпотентности: строка 16–64 символа, скоупится пользователем',
                schema: new OA\Schema(type: 'string', minLength: 16, maxLength: 64),
                example: 'order-01J8Z6Q2X9T3M4K5N6P7R8S9TA',
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Адреса забора и доставки, посылка и транспорт',
            content: new OA\JsonContent(
                ref: new Model(type: CreateOrderRequest::class),
                example: [
                    'pickup' => ['district' => 'Тверской', 'street' => 'Тверская', 'house' => '1', 'latitude' => 55.7558, 'longitude' => 37.6173],
                    'dropoff' => ['district' => 'Арбат', 'street' => 'Арбатская', 'house' => '2', 'latitude' => 55.75, 'longitude' => 37.6],
                    'parcel' => ['weight_grams' => 1500, 'dimensions' => ['length' => 30, 'width' => 20, 'height' => 10]],
                    'transport' => 'light',
                    'light_vehicle_kind' => 'bicycle',
                    'is_paid_parking' => false,
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Заказ создан; заголовок `Location` ведёт на карточку заказа',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'data', type: 'object', properties: [
                        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                        new OA\Property(property: 'number', type: 'string', example: 'CRG-2026-000123'),
                        new OA\Property(property: 'tracking_code', type: 'string', example: 'trk_9f3a1c5e7b2d4f60'),
                        new OA\Property(property: 'status', type: 'string', example: 'created'),
                        new OA\Property(property: 'price', type: 'object', properties: [
                            new OA\Property(property: 'amount', type: 'integer', example: 23400, description: 'Сумма в минорных единицах'),
                            new OA\Property(property: 'currency', type: 'string', example: 'RUB'),
                        ]),
                        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
                    ]),
                ]),
            ),
            new OA\Response(response: 400, description: 'Ключ идемпотентности отсутствует или неверного формата', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 403, description: 'Нет права создания или почта не подтверждена', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Запрос с этим ключом ещё выполняется', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации, конфликт ключа или адрес вне зоны обслуживания', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 429, description: 'Слишком много запросов', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 503, description: 'Провайдер расстояний недоступен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        #[MapRequestPayload(serializationContext: [AbstractNormalizer::ALLOW_EXTRA_ATTRIBUTES => false])]
        CreateOrderRequest $payload,
    ): JsonResponse {
        $userId = $user->getUserIdentifier();
        $profile = ($this->readProfile)($userId);

        if (!$this->access->isGranted(Permission::ORDER_CREATE)) {
            throw new AccessDeniedException();
        }

        if (!$profile->emailVerified()) {
            throw EmailNotVerified::create();
        }

        $this->rateLimiter->consume('orders_create', $userId);

        $order = ($this->createOrder)(new CreateOrderCommand(
            $userId,
            self::address($payload->pickup),
            self::address($payload->dropoff),
            self::parcel($payload->parcel),
            TransportType::from($payload->transport),
            null === $payload->light_vehicle_kind ? null : LightTransportKind::from($payload->light_vehicle_kind),
            $this->requestedAt($payload->requested_at),
            $payload->is_paid_parking,
        ));

        $response = new JsonResponse(OrderResponse::created($order), Response::HTTP_CREATED);
        $response->headers->set('Location', '/api/v1/orders/'.$order->id());

        return $response;
    }

    private static function address(?AddressRequest $payload): Address
    {
        \assert($payload instanceof AddressRequest);
        \assert(null !== $payload->latitude && null !== $payload->longitude);

        return new Address(
            $payload->district,
            $payload->street,
            $payload->house,
            new Coordinates($payload->latitude, $payload->longitude),
        );
    }

    private static function parcel(?ParcelPayload $payload): Parcel
    {
        \assert($payload instanceof ParcelPayload);

        return $payload->toDomain();
    }

    private function requestedAt(?string $value): \DateTimeImmutable
    {
        $timezone = new \DateTimeZone($this->timezone);

        if (null === $value) {
            return $this->clock->now()->setTimezone($timezone);
        }

        return (new \DateTimeImmutable($value))->setTimezone($timezone);
    }
}
