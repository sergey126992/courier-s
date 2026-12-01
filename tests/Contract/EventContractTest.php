<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Dispatch\Event\CourierAssigned;
use App\Domain\Identity\Event\UserContactChanged;
use App\Domain\Order\Event\OrderCreated;
use App\Domain\Order\Event\OrderDelivered;
use App\Domain\Order\Event\OrderFailed;
use App\Domain\Order\Event\OrderPickedUp;
use App\Domain\Order\OrderStatus;
use App\Infrastructure\Notifications\EventPayloadFactory;
use App\Infrastructure\Notifications\Schema\EventSchemaValidator;
use App\Infrastructure\Outbox\MappedEventNameResolver;
use App\Tests\Support\Notifications\FixedNotifierIdentifiers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Контрактный уровень: исходящие события `courier-s` проходят общие схемы `*.v1.json`.
 *
 * Конверт строится настоящей фабрикой из настоящего доменного события, а проверяется тем же
 * валидатором, что и публикатор: расхождение с договором сервиса оповещений ловится здесь.
 * Идентификаторы в контракте числовые — их выдаёт порт псевдоидентификаторов.
 */
final class EventContractTest extends TestCase
{
    private const string SCHEMA_DIRECTORY = __DIR__.'/../../contracts/notifications';

    private const string LOCALE = 'ru';

    private FixedNotifierIdentifiers $identifiers;

    protected function setUp(): void
    {
        $this->identifiers = new FixedNotifierIdentifiers();
    }

    /**
     * @return array<string, array{object, string}>
     */
    public static function outgoingEvents(): array
    {
        $occurredAt = new \DateTimeImmutable('2026-11-23T12:00:00+03:00');
        $orderId = Uuid::v7()->toRfc4122();
        $senderId = Uuid::v7()->toRfc4122();
        $courierId = Uuid::v7()->toRfc4122();
        $assignmentId = Uuid::v7()->toRfc4122();
        $userId = Uuid::v7()->toRfc4122();

        return [
            'order.created' => [
                new OrderCreated($orderId, 'ORD-20261123-0001', 'TRK-0001', $senderId, OrderStatus::Created, $occurredAt),
                'order.created',
            ],
            'order.assigned' => [
                new CourierAssigned($assignmentId, $orderId, 'TRK-0001', $senderId, $courierId, 'nearest', $occurredAt),
                'order.assigned',
            ],
            'order.picked_up' => [
                new OrderPickedUp($orderId, 'TRK-0001', $senderId, $assignmentId, $courierId, $occurredAt),
                'order.picked_up',
            ],
            'order.delivered' => [
                new OrderDelivered($orderId, 'TRK-0001', $senderId, $assignmentId, $courierId, $occurredAt),
                'order.delivered',
            ],
            'order.failed' => [
                new OrderFailed($orderId, 'TRK-0001', $senderId, $assignmentId, $courierId, 'customer_unavailable', $occurredAt),
                'order.failed',
            ],
            'user.contact_changed' => [
                new UserContactChanged($userId, 'recipient@example.com', $occurredAt),
                'user.contact_changed',
            ],
        ];
    }

    #[Test]
    #[DataProvider('outgoingEvents')]
    public function realEnvelopePassesItsContract(object $event, string $expectedType): void
    {
        $envelope = $this->envelope($event);

        self::assertSame($expectedType, $envelope['event_type']);
        self::assertSame('v1', $envelope['schema_version']);
        self::assertSame(1, (new MappedEventNameResolver())->resolve($event)['version']);
        self::assertNull($this->validator()->check($expectedType, $envelope));
    }

    #[Test]
    public function ourPayloadsMatchTheMountedV1Catalog(): void
    {
        $files = glob(self::SCHEMA_DIRECTORY.'/*.v1.json') ?: [];
        self::assertCount(8, $files, 'В общем каталоге восемь схем v1.');
        self::assertSame([], glob(self::SCHEMA_DIRECTORY.'/*.v2.json') ?: [], 'Схем v2 в каталоге больше нет.');

        foreach (self::outgoingEvents() as [$event, $type]) {
            $envelope = $this->envelope($event);

            self::assertNull(
                $this->validator()->check($type, $envelope),
                \sprintf('Payload события %s соответствует схеме каталога.', $type),
            );
        }
    }

    #[Test]
    public function identificationFieldsUseNotifierIdentifiers(): void
    {
        $occurredAt = new \DateTimeImmutable('2026-11-23T12:00:00+03:00');
        $orderId = Uuid::v7()->toRfc4122();
        $senderId = Uuid::v7()->toRfc4122();

        $envelope = $this->envelope(new CourierAssigned(
            Uuid::v7()->toRfc4122(),
            $orderId,
            'TRK-0001',
            $senderId,
            Uuid::v7()->toRfc4122(),
            'nearest',
            $occurredAt,
        ));

        /** @var array<string, mixed> $payload */
        $payload = $envelope['payload'];

        self::assertSame($this->identifiers->forOrder($orderId), $envelope['aggregate_id']);
        self::assertSame($this->identifiers->forOrder($orderId), $payload['order_id']);
        self::assertSame($this->identifiers->forUser($senderId), $payload['sender_id']);
        self::assertIsInt($payload['courier_id']);
        self::assertIsInt($payload['assignment_id']);
        self::assertSame($envelope['message_id'], $payload['event_id']);
    }

    #[Test]
    public function unknownEventTypeIsReported(): void
    {
        $envelope = $this->envelope($this->orderCreatedEvent());

        self::assertSame(EventSchemaValidator::UNKNOWN, $this->validator()->check('order.refunded', $envelope));
    }

    #[Test]
    public function unknownSchemaVersionIsReported(): void
    {
        $envelope = $this->envelope($this->orderCreatedEvent());
        $envelope['schema_version'] = 'v2';

        self::assertSame(EventSchemaValidator::UNKNOWN, $this->validator()->check('order.created', $envelope));
    }

    #[Test]
    public function missingRequiredPayloadFieldIsReported(): void
    {
        $envelope = $this->envelope($this->pickedUpEvent());

        /** @var array<string, mixed> $payload */
        $payload = $envelope['payload'];
        unset($payload['tracking_code']);
        $envelope['payload'] = $payload;

        self::assertSame(EventSchemaValidator::INVALID, $this->validator()->check('order.picked_up', $envelope));
    }

    #[Test]
    public function nonIntegerOrderIdIsReported(): void
    {
        $envelope = $this->envelope($this->pickedUpEvent());

        /** @var array<string, mixed> $payload */
        $payload = $envelope['payload'];
        $payload['order_id'] = '0190c3f2-9a1e-7c4b-8f0d-2b6a5c7d8e9f';
        $envelope['payload'] = $payload;

        self::assertSame(EventSchemaValidator::INVALID, $this->validator()->check('order.picked_up', $envelope));
    }

    #[Test]
    public function nonUuidEventIdIsReported(): void
    {
        $envelope = $this->envelope($this->pickedUpEvent());

        /** @var array<string, mixed> $payload */
        $payload = $envelope['payload'];
        $payload['event_id'] = '42';
        $envelope['payload'] = $payload;

        self::assertSame(EventSchemaValidator::INVALID, $this->validator()->check('order.picked_up', $envelope));
    }

    #[Test]
    public function foreignStatusIsReported(): void
    {
        $envelope = $this->envelope($this->pickedUpEvent());

        /** @var array<string, mixed> $payload */
        $payload = $envelope['payload'];
        $payload['status'] = 'delivered';
        $envelope['payload'] = $payload;

        self::assertSame(EventSchemaValidator::INVALID, $this->validator()->check('order.picked_up', $envelope));
    }

    #[Test]
    public function nonDateTimeOccurredAtIsReported(): void
    {
        $envelope = $this->envelope($this->pickedUpEvent());

        /** @var array<string, mixed> $payload */
        $payload = $envelope['payload'];
        $payload['occurred_at'] = 'yesterday';
        $envelope['payload'] = $payload;

        self::assertSame(EventSchemaValidator::INVALID, $this->validator()->check('order.picked_up', $envelope));
    }

    #[Test]
    public function validatorRejectsEverythingWhenCatalogIsMissing(): void
    {
        $envelope = $this->envelope($this->pickedUpEvent());

        $validator = new EventSchemaValidator(__DIR__.'/missing-contracts');

        self::assertSame(EventSchemaValidator::UNKNOWN, $validator->check('order.picked_up', $envelope));
    }

    #[Test]
    public function applicationDoesNotKeepCopiesOfSharedSchemas(): void
    {
        $root = __DIR__.'/../..';
        $violations = [];

        foreach (['src', 'config', 'tests'] as $directory) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root.'/'.$directory, \FilesystemIterator::SKIP_DOTS),
            );

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if ('json' === $file->getExtension()
                    && str_contains((string) file_get_contents($file->getPathname()), 'x-event-type')
                ) {
                    $violations[] = $file->getPathname();
                }
            }
        }

        self::assertSame(
            [],
            $violations,
            'Общие схемы живут только в каталоге контрактов, копий в приложении нет.',
        );
    }

    private function orderCreatedEvent(): OrderCreated
    {
        return new OrderCreated(
            Uuid::v7()->toRfc4122(),
            'ORD-20261123-0002',
            'TRK-0002',
            Uuid::v7()->toRfc4122(),
            OrderStatus::Created,
            new \DateTimeImmutable('2026-11-23T12:00:00+03:00'),
        );
    }

    private function pickedUpEvent(): OrderPickedUp
    {
        return new OrderPickedUp(
            Uuid::v7()->toRfc4122(),
            'TRK-0004',
            Uuid::v7()->toRfc4122(),
            Uuid::v7()->toRfc4122(),
            Uuid::v7()->toRfc4122(),
            new \DateTimeImmutable('2026-11-23T12:00:00+03:00'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function envelope(object $event): array
    {
        $name = (new MappedEventNameResolver())->resolve($event);
        $built = (new EventPayloadFactory(self::LOCALE, $this->identifiers))->build(
            $event,
            $name,
            Uuid::v7()->toRfc4122(),
            'correlation-0001',
            new \DateTimeImmutable('2026-11-23T12:00:00+03:00'),
        );

        return $built['envelope'];
    }

    private function validator(): EventSchemaValidator
    {
        return new EventSchemaValidator(self::SCHEMA_DIRECTORY);
    }
}
