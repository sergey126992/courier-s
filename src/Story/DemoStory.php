<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Dispatch\SelectionStrategyKey;
use App\Domain\Geography\Address;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\Role;
use App\Domain\Identity\TransportType;
use App\Domain\Order\OrderNumber;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\TrackingCode;
use App\Domain\Pricing\BreakdownCode;
use App\Domain\Pricing\BreakdownLine;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\Parcel;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Tracking\TrackingPointSource;
use App\Factory\Dispatch\AssignmentFactory;
use App\Factory\Dispatch\CourierProfileFactory;
use App\Factory\Dispatch\CourierShiftFactory;
use App\Factory\Geography\DemoGeometry;
use App\Factory\Geography\ServiceAreaFactory;
use App\Factory\Geography\ZoneFactory;
use App\Factory\Identity\SenderProfileFactory;
use App\Factory\Identity\UserFactory;
use App\Factory\Order\OrderFactory;
use App\Factory\Order\OrderStatusHistoryFactory;
use App\Factory\Tracking\AssignmentPositionFactory;
use App\Factory\Tracking\CourierLastPositionFactory;
use App\Factory\Tracking\TrackingPointFactory;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\AssignmentRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Демонстрационный набор курьерской службы (пункт 38 плана).
 *
 * Набор воспроизводим с нуля: двенадцать учётных записей всех ролей с
 * подтверждённой почтой и известным паролем, восемь зон, смены курьеров
 * (открытые и закрытые), двадцать заказов во всех статусах с историей
 * переходов, назначениями, последними позициями и геоточками.
 *
 * Побочных эффектов нет: записи создаются фабриками напрямую, без доменных
 * сценариев, поэтому события журнала и уведомления не порождаются. Инварианты
 * при этом соблюдаются: адреса, посылки и цены строятся доменными объектами,
 * путь истории проверяется правилами переходов, а планировка заказов не
 * нарушает частичный уникальный индекс активных назначений.
 */
#[AsFixture(name: 'demo')]
final class DemoStory extends Story
{
    /**
     * Код зоны, в которой лежат все демонстрационные адреса.
     */
    public const string HOME_ZONE = 'center';

    /**
     * База номеров демо-заказов: настоящая последовательность начинается с 1,
     * поэтому демо-блок 900001…900020 с ней не пересечётся.
     */
    private const int NUMBER_BASE = 900000;

    /**
     * Почта отправителей по кругу: заказы распределены между тремя аккаунтами.
     */
    private const array SENDER_EMAILS = [
        'sender@courier.test',
        'sender2@courier.test',
        'sender3@courier.test',
    ];

    /**
     * Учётные записи демонстрации: адреса фиксированы, на них опираются README
     * и сценарий показа.
     *
     * @var list<array{email: string, name: string, role: Role, transport?: TransportType, kind?: LightTransportKind}>
     */
    private const array ACCOUNTS = [
        ['email' => 'sender@courier.test', 'name' => 'Отправитель Демо', 'role' => Role::Sender],
        ['email' => 'sender2@courier.test', 'name' => 'Отправитель Демо 2', 'role' => Role::Sender],
        ['email' => 'sender3@courier.test', 'name' => 'Отправитель Демо 3', 'role' => Role::Sender],
        ['email' => 'dispatcher@courier.test', 'name' => 'Диспетчер Демо', 'role' => Role::Dispatcher],
        ['email' => 'dispatcher2@courier.test', 'name' => 'Диспетчер Демо 2', 'role' => Role::Dispatcher],
        ['email' => 'admin@courier.test', 'name' => 'Администратор Демо', 'role' => Role::Admin],
        ['email' => 'courier@courier.test', 'name' => 'Курьер Демо', 'role' => Role::Courier, 'transport' => TransportType::Light, 'kind' => LightTransportKind::Bicycle],
        ['email' => 'courier2@courier.test', 'name' => 'Курьер Демо 2', 'role' => Role::Courier, 'transport' => TransportType::OnFoot],
        ['email' => 'courier3@courier.test', 'name' => 'Курьер Демо 3', 'role' => Role::Courier, 'transport' => TransportType::Light, 'kind' => LightTransportKind::EBike],
        ['email' => 'courier4@courier.test', 'name' => 'Курьер Демо 4', 'role' => Role::Courier, 'transport' => TransportType::Light, 'kind' => LightTransportKind::Scooter],
        ['email' => 'courier5@courier.test', 'name' => 'Курьер Демо 5', 'role' => Role::Courier, 'transport' => TransportType::Car],
        ['email' => 'courier6@courier.test', 'name' => 'Курьер Демо 6', 'role' => Role::Courier, 'transport' => TransportType::OnFoot],
    ];

    /**
     * Зоны: домашняя зона `center` покрывает демо-адреса, остальные лежат вне её
     * прямоугольника, поэтому выбор зоны по адресу остаётся однозначным.
     *
     * @var list<array{code: string, name: string, latitude: float, longitude: float, latitude_delta: float, longitude_delta: float, base_fee: int}>
     */
    private const array ZONES = [
        ['code' => self::HOME_ZONE, 'name' => 'Москва, центр', 'latitude' => 55.7558, 'longitude' => 37.6155, 'latitude_delta' => 0.02, 'longitude_delta' => 0.03, 'base_fee' => 14900],
        ['code' => 'north', 'name' => 'Москва, север', 'latitude' => 55.95, 'longitude' => 37.6, 'latitude_delta' => 0.06, 'longitude_delta' => 0.08, 'base_fee' => 21900],
        ['code' => 'south', 'name' => 'Москва, юг', 'latitude' => 55.55, 'longitude' => 37.6, 'latitude_delta' => 0.06, 'longitude_delta' => 0.08, 'base_fee' => 20900],
        ['code' => 'east', 'name' => 'Москва, восток', 'latitude' => 55.75, 'longitude' => 37.85, 'latitude_delta' => 0.06, 'longitude_delta' => 0.08, 'base_fee' => 20900],
        ['code' => 'west', 'name' => 'Москва, запад', 'latitude' => 55.75, 'longitude' => 37.35, 'latitude_delta' => 0.06, 'longitude_delta' => 0.08, 'base_fee' => 20900],
        ['code' => 'north-east', 'name' => 'Область, северо-восток', 'latitude' => 56.0, 'longitude' => 38.0, 'latitude_delta' => 0.05, 'longitude_delta' => 0.06, 'base_fee' => 25900],
        ['code' => 'south-west', 'name' => 'Область, юго-запад', 'latitude' => 55.5, 'longitude' => 37.2, 'latitude_delta' => 0.05, 'longitude_delta' => 0.06, 'base_fee' => 25900],
        ['code' => 'region', 'name' => 'Область, дальняя', 'latitude' => 56.3, 'longitude' => 37.6, 'latitude_delta' => 0.1, 'longitude_delta' => 0.15, 'base_fee' => 29900],
    ];

    /**
     * Районы внутри зон: показывают, какие части города покрыты обслуживанием.
     *
     * @var list<array{zone: string, district: string, latitude: float, longitude: float, latitude_delta: float, longitude_delta: float}>
     */
    private const array SERVICE_AREAS = [
        ['zone' => self::HOME_ZONE, 'district' => 'Тверской', 'latitude' => 55.7600, 'longitude' => 37.6100, 'latitude_delta' => 0.01, 'longitude_delta' => 0.012],
        ['zone' => self::HOME_ZONE, 'district' => 'Арбат', 'latitude' => 55.7500, 'longitude' => 37.5950, 'latitude_delta' => 0.008, 'longitude_delta' => 0.01],
        ['zone' => 'north', 'district' => 'Савеловский', 'latitude' => 55.95, 'longitude' => 37.6, 'latitude_delta' => 0.02, 'longitude_delta' => 0.03],
        ['zone' => 'south', 'district' => 'Даниловский', 'latitude' => 55.55, 'longitude' => 37.6, 'latitude_delta' => 0.02, 'longitude_delta' => 0.03],
        ['zone' => 'east', 'district' => 'Измайлово', 'latitude' => 55.75, 'longitude' => 37.85, 'latitude_delta' => 0.02, 'longitude_delta' => 0.03],
    ];

    /**
     * Курьеры с открытой сменой: именно их видит подбор кандидатов.
     *
     * `courier4@` в плане заказов везёт заказ в работе, но его смена закрыта:
     * так видно, что статус назначения и смена живут отдельно. `courier2@`
     * остаётся вовсе без смены — пример «вне смены».
     *
     * @var list<string>
     */
    private const array OPEN_SHIFT_COURIERS = [
        'courier@courier.test',
        'courier3@courier.test',
        'courier5@courier.test',
        'courier6@courier.test',
    ];

    /**
     * Последние позиции свободных курьеров: без них подбор не знает расстояния
     * до забора, и кандидат получает худший ранг.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const array COURIER_POSITIONS = [
        'courier@courier.test' => [55.766593, 37.6054],
        'courier3@courier.test' => [55.746877, 37.6054],
        'courier6@courier.test' => [55.7515, 37.5938],
    ];

    /**
     * План заказов: статус, транспорт и курьер.
     *
     * Активных назначений ровно три — по одному на курьера, поэтому частичный
     * уникальный индекс `assignments_one_active_per_courier` не нарушается.
     *
     * @var list<array{status: OrderStatus, transport: TransportType, kind: LightTransportKind|null, courier: string|null}>
     */
    private const array ORDER_PLAN = [
        ['status' => OrderStatus::Created, 'transport' => TransportType::Light, 'kind' => LightTransportKind::Bicycle, 'courier' => null],
        ['status' => OrderStatus::Created, 'transport' => TransportType::OnFoot, 'kind' => null, 'courier' => null],
        ['status' => OrderStatus::Created, 'transport' => TransportType::Car, 'kind' => null, 'courier' => null],
        ['status' => OrderStatus::Assigned, 'transport' => TransportType::OnFoot, 'kind' => null, 'courier' => 'courier2@courier.test'],
        ['status' => OrderStatus::Accepted, 'transport' => TransportType::Car, 'kind' => null, 'courier' => 'courier5@courier.test'],
        ['status' => OrderStatus::PickedUp, 'transport' => TransportType::Light, 'kind' => LightTransportKind::Scooter, 'courier' => 'courier4@courier.test'],
        ['status' => OrderStatus::Delivered, 'transport' => TransportType::Light, 'kind' => LightTransportKind::Bicycle, 'courier' => 'courier@courier.test'],
        ['status' => OrderStatus::Delivered, 'transport' => TransportType::OnFoot, 'kind' => null, 'courier' => 'courier6@courier.test'],
        ['status' => OrderStatus::Delivered, 'transport' => TransportType::Light, 'kind' => LightTransportKind::EBike, 'courier' => 'courier3@courier.test'],
        ['status' => OrderStatus::Delivered, 'transport' => TransportType::Car, 'kind' => null, 'courier' => 'courier5@courier.test'],
        ['status' => OrderStatus::Delivered, 'transport' => TransportType::Light, 'kind' => LightTransportKind::Scooter, 'courier' => 'courier4@courier.test'],
        ['status' => OrderStatus::Delivered, 'transport' => TransportType::Light, 'kind' => LightTransportKind::Bicycle, 'courier' => 'courier@courier.test'],
        ['status' => OrderStatus::Delivered, 'transport' => TransportType::OnFoot, 'kind' => null, 'courier' => 'courier2@courier.test'],
        ['status' => OrderStatus::Delivered, 'transport' => TransportType::Light, 'kind' => LightTransportKind::EBike, 'courier' => 'courier3@courier.test'],
        ['status' => OrderStatus::Closed, 'transport' => TransportType::Light, 'kind' => LightTransportKind::Bicycle, 'courier' => 'courier@courier.test'],
        ['status' => OrderStatus::Closed, 'transport' => TransportType::OnFoot, 'kind' => null, 'courier' => 'courier6@courier.test'],
        ['status' => OrderStatus::Cancelled, 'transport' => TransportType::Light, 'kind' => LightTransportKind::Bicycle, 'courier' => null],
        ['status' => OrderStatus::Cancelled, 'transport' => TransportType::Car, 'kind' => null, 'courier' => null],
        ['status' => OrderStatus::Cancelled, 'transport' => TransportType::OnFoot, 'kind' => null, 'courier' => null],
        ['status' => OrderStatus::Failed, 'transport' => TransportType::Light, 'kind' => LightTransportKind::EBike, 'courier' => 'courier3@courier.test'],
    ];

    /**
     * @var array<string, UserRecord>
     */
    private array $users = [];

    /**
     * @var array<string, ZoneRecord>
     */
    private array $zones = [];

    private readonly \DateTimeImmutable $now;

    /**
     * @param string                  $password пароль всех демонстрационных учётных записей
     * @param \DateTimeImmutable|null $now      момент запуска: от него строятся даты набора
     */
    public function __construct(
        private readonly string $password = UserFactory::DEFAULT_PASSWORD,
        ?\DateTimeImmutable $now = null,
    ) {
        $this->now = $now ?? new \DateTimeImmutable();
    }

    public function build(): void
    {
        $passwordHash = password_hash($this->password, \PASSWORD_DEFAULT);

        $this->createAccounts($passwordHash);
        $this->createZones();
        $this->createShifts();
        $this->createCourierPositions();
        $this->createOrders();
    }

    /**
     * Учётные записи всех ролей с профилями.
     */
    private function createAccounts(string $passwordHash): void
    {
        foreach (self::ACCOUNTS as $account) {
            $user = UserFactory::createOne([
                'email' => $account['email'],
                'name' => $account['name'],
                'role' => $account['role'],
                'passwordHash' => $passwordHash,
            ]);

            match ($account['role']) {
                Role::Sender => SenderProfileFactory::createOne(['user' => $user]),
                Role::Courier => $this->createCourierProfile($user, $account),
                Role::Dispatcher, Role::Admin => null,
            };

            $this->users[$account['email']] = $user;
        }
    }

    /**
     * Профиль курьера: транспорт и вид лёгкого транспорта из набора.
     *
     * @param array{email: string, name: string, role: Role, transport?: TransportType, kind?: LightTransportKind} $account
     */
    private function createCourierProfile(UserRecord $user, array $account): void
    {
        $transport = $account['transport'] ?? TransportType::OnFoot;
        $kind = $account['kind'] ?? null;

        CourierProfileFactory::createOne([
            'user' => $user,
            'transportType' => $transport->value,
            'lightTransportKind' => $kind?->value,
        ]);
    }

    /**
     * Зоны обслуживания и районы внутри них.
     */
    private function createZones(): void
    {
        foreach (self::ZONES as $zone) {
            $this->zones[$zone['code']] = ZoneFactory::createOne([
                'code' => $zone['code'],
                'name' => $zone['name'],
                'boundary' => DemoGeometry::square($zone['latitude'], $zone['longitude'], $zone['latitude_delta'], $zone['longitude_delta']),
                'baseFeeAmount' => $zone['base_fee'],
            ]);
        }

        foreach (self::SERVICE_AREAS as $area) {
            ServiceAreaFactory::createOne([
                'zone' => $this->zones[$area['zone']],
                'district' => $area['district'],
                'boundary' => DemoGeometry::square($area['latitude'], $area['longitude'], $area['latitude_delta'], $area['longitude_delta']),
            ]);
        }
    }

    /**
     * Смены курьеров: открытые у свободных, закрытая — у courier4@.
     */
    private function createShifts(): void
    {
        $zone = $this->zones[self::HOME_ZONE];
        $startedAt = $this->now->modify('-8 hours');

        foreach ($this->couriers() as $email => $courier) {
            if (\in_array($email, self::OPEN_SHIFT_COURIERS, true)) {
                CourierShiftFactory::createOne([
                    'courier' => $courier,
                    'startedAt' => $this->now->modify('-6 hours'),
                    'zone' => $zone,
                ]);

                continue;
            }

            if ('courier4@courier.test' === $email) {
                CourierShiftFactory::createOne([
                    'courier' => $courier,
                    'startedAt' => $startedAt,
                    'zone' => $zone,
                    'endedAt' => $this->now->modify('-2 hours'),
                ]);
            }
        }
    }

    /**
     * Последние позиции свободных курьеров.
     */
    private function createCourierPositions(): void
    {
        foreach (self::COURIER_POSITIONS as $email => [$latitude, $longitude]) {
            CourierLastPositionFactory::createOne([
                'courier' => $this->users[$email],
                'latitude' => number_format($latitude, 6, '.', ''),
                'longitude' => number_format($longitude, 6, '.', ''),
                'recordedAt' => $this->now->modify('-5 minutes'),
            ]);
        }
    }

    /**
     * Заказы со всеми статусами, историей, назначениями и геоточками.
     */
    private function createOrders(): void
    {
        $year = (int) $this->now->format('Y');
        $count = \count(self::ORDER_PLAN);

        foreach (self::ORDER_PLAN as $index => $plan) {
            $requestedAt = $this->requestedAt($index, $count);
            $senderEmail = self::SENDER_EMAILS[$index % \count(self::SENDER_EMAILS)];

            $quote = self::priceQuote($plan['transport'], $plan['kind'], $index);

            $order = OrderFactory::createOne([
                'number' => OrderNumber::fromSequence(self::NUMBER_BASE + $index + 1, $year)->value(),
                'trackingCode' => TrackingCode::fromString(\sprintf('trk_demo%08d', $index + 1))->value(),
                'sender' => $this->users[$senderEmail],
                'zone' => $this->zones[self::HOME_ZONE],
                'transportType' => $plan['transport']->value,
                'lightTransportKind' => null === $plan['kind'] ? null : $plan['kind']->value,
                'pickupAddress' => new Address('Тверской', 'Тверская улица', (string) (1 + $index), new Coordinates(55.7576, 37.6054)),
                'dropoffAddress' => new Address('Арбат', 'Улица Арбат', (string) (10 + $index), new Coordinates(55.7515, 37.5938)),
                'parcel' => new Parcel(1000 + $index * 100, 30, 20, 10, Money::rub(500000)),
                'priceAmount' => $quote->total()->amount(),
                'priceCurrency' => $quote->total()->currency(),
                'priceBreakdown' => $quote,
                'distanceKm' => number_format($quote->distance()->kilometers(), 3, '.', ''),
                'etaMinutes' => $quote->etaMinutes(),
                'requestedAt' => $requestedAt,
                'status' => $plan['status'],
            ]);

            $this->createHistory($order, $plan['status'], $requestedAt, $senderEmail);

            if (null !== $plan['courier']) {
                $assignment = $this->createAssignment($order, $plan, $requestedAt);

                if (OrderStatus::PickedUp === $plan['status']) {
                    $this->createTrackingPoints($assignment, $order, $requestedAt);
                }
            }
        }
    }

    /**
     * Цена заказа: итог складывается из базовой ставки и расстояния.
     */
    private static function priceQuote(TransportType $transport, ?LightTransportKind $kind, int $index): PriceQuote
    {
        $base = match ($transport) {
            TransportType::OnFoot => 9900,
            TransportType::Light => 14900,
            TransportType::Car => 24900,
        };

        $distance = 2500 + $index * 300;

        return new PriceQuote(
            $transport,
            $kind,
            Distance::fromKilometers(1.2 + $index * 0.3),
            15 + $index,
            Money::rub($base + $distance),
            [
                new BreakdownLine(BreakdownCode::Base, BreakdownCode::Base->label(), Money::rub($base)),
                new BreakdownLine(BreakdownCode::Distance, BreakdownCode::Distance->label(), Money::rub($distance)),
            ],
        );
    }

    /**
     * История статусов: полный путь до текущего статуса.
     *
     * Каждая пара проверяется правилами домена — история не может содержать
     * недопустимый переход. Последняя запись всегда равна статусу заказа.
     */
    private function createHistory(
        OrderRecord $order,
        OrderStatus $status,
        \DateTimeImmutable $requestedAt,
        string $senderEmail,
    ): void {
        $previous = null;

        foreach (self::statusPath($status) as $step => $to) {
            if (null !== $previous && !$previous->canTransitionTo($to)) {
                throw new \LogicException(\sprintf('Недопустимый переход истории демо-заказа: %s → %s.', $previous->value, $to->value));
            }

            OrderStatusHistoryFactory::createOne([
                'order' => $order,
                'from' => $previous,
                'to' => $to,
                'author' => null === $previous ? $this->users[$senderEmail] : $this->users['dispatcher@courier.test'],
                'occurredAt' => $requestedAt->modify(\sprintf('+%d minutes', $step * 10)),
            ]);

            $previous = $to;
        }
    }

    /**
     * Путь статусов до итогового значения (ЧТЗ, раздел переходов заказа).
     *
     * @return list<OrderStatus>
     */
    private static function statusPath(OrderStatus $status): array
    {
        return match ($status) {
            OrderStatus::Created => [OrderStatus::Created],
            OrderStatus::Assigned => [OrderStatus::Created, OrderStatus::Assigned],
            OrderStatus::Accepted => [OrderStatus::Created, OrderStatus::Assigned, OrderStatus::Accepted],
            OrderStatus::PickedUp => [OrderStatus::Created, OrderStatus::Assigned, OrderStatus::Accepted, OrderStatus::PickedUp],
            OrderStatus::Delivered => [OrderStatus::Created, OrderStatus::Assigned, OrderStatus::Accepted, OrderStatus::PickedUp, OrderStatus::Delivered],
            OrderStatus::Closed => [OrderStatus::Created, OrderStatus::Assigned, OrderStatus::Accepted, OrderStatus::PickedUp, OrderStatus::Delivered, OrderStatus::Closed],
            OrderStatus::Cancelled => [OrderStatus::Created, OrderStatus::Cancelled],
            OrderStatus::Failed => [OrderStatus::Created, OrderStatus::Assigned, OrderStatus::Accepted, OrderStatus::PickedUp, OrderStatus::Failed],
        };
    }

    /**
     * Назначение курьера: статус назначения совпадает со статусом заказа.
     *
     * @param array{status: OrderStatus, transport: TransportType, kind: LightTransportKind|null, courier: string|null} $plan
     */
    private function createAssignment(OrderRecord $order, array $plan, \DateTimeImmutable $requestedAt): AssignmentRecord
    {
        $status = match ($plan['status']) {
            OrderStatus::Assigned => AssignmentStatus::Assigned,
            OrderStatus::Accepted => AssignmentStatus::Accepted,
            OrderStatus::PickedUp => AssignmentStatus::PickedUp,
            OrderStatus::Delivered, OrderStatus::Closed => AssignmentStatus::Delivered,
            OrderStatus::Failed => AssignmentStatus::Failed,
            default => throw new \LogicException(\sprintf('У заказа в статусе «%s» не бывает назначения.', $plan['status']->value)),
        };

        return AssignmentFactory::createOne([
            'order' => $order,
            'courier' => $this->users[(string) $plan['courier']],
            'status' => $status->value,
            'strategy' => SelectionStrategyKey::NEAREST,
            'distanceToPickupKm' => '1.500',
            'assignedAt' => $requestedAt->modify('+30 minutes'),
        ]);
    }

    /**
     * Геоточки активного назначения, последняя позиция и позиция курьера.
     */
    private function createTrackingPoints(AssignmentRecord $assignment, OrderRecord $order, \DateTimeImmutable $requestedAt): void
    {
        $courier = $assignment->courier();
        $assignedAt = $requestedAt->modify('+30 minutes');

        /** @var list<array{0: float, 1: float, 2: int}> $points */
        $points = [
            [55.7558, 37.6173, 18],
            [55.7530, 37.6100, 21],
            [55.7515, 37.5938, 24],
        ];

        $latitude = '0.000000';
        $longitude = '0.000000';
        $recordedAt = $assignedAt;

        foreach ($points as [$pointLatitude, $pointLongitude, $minutes]) {
            $latitude = number_format($pointLatitude, 6, '.', '');
            $longitude = number_format($pointLongitude, 6, '.', '');
            $recordedAt = $assignedAt->modify(\sprintf('+%d minutes', $minutes));

            TrackingPointFactory::createOne([
                'assignment' => $assignment,
                'order' => $order,
                'courier' => $courier,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'source' => TrackingPointSource::Courier->value,
                'recordedAt' => $recordedAt,
            ]);
        }

        AssignmentPositionFactory::createOne([
            'assignment' => $assignment,
            'order' => $order,
            'courier' => $courier,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'recordedAt' => $recordedAt,
        ]);

        CourierLastPositionFactory::createOne([
            'courier' => $courier,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'recordedAt' => $recordedAt,
        ]);
    }

    /**
     * Момент заявки: равномерно по прошедшей части текущего месяца.
     *
     * Так отчёт за период по умолчанию (с первого числа) показывает ненулевые
     * значения в любой день демонстрации, а повторный запуск даёт ту же картину.
     */
    private function requestedAt(int $index, int $count): \DateTimeImmutable
    {
        $monthStart = $this->now->modify('first day of this month')->setTime(0, 0);

        // Запас в два часа: история и вручение должны попасть в прошлое.
        $latest = $this->now->modify('-2 hours');

        if ($latest < $monthStart) {
            $latest = $monthStart;
        }

        $span = $latest->getTimestamp() - $monthStart->getTimestamp();
        $offset = $count > 1 ? \intdiv($span * $index, $count - 1) : 0;

        return $monthStart->modify(\sprintf('+%d seconds', $offset));
    }

    /**
     * Курьеры набора: почта → запись пользователя.
     *
     * @return array<string, UserRecord>
     */
    private function couriers(): array
    {
        $couriers = [];

        foreach (self::ACCOUNTS as $account) {
            if (Role::Courier === $account['role']) {
                $couriers[$account['email']] = $this->users[$account['email']];
            }
        }

        return $couriers;
    }
}
