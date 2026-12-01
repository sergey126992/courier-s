<?php

declare(strict_types=1);

namespace App\Tests\Unit\Workflow;

use App\Domain\Identity\Role;
use App\Domain\Order\Exception\OrderStatusTransitionNotAllowed;
use App\Domain\Order\OrderStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Workflow\Guard\DeliveryRequiresPickupGuard;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

/**
 * Вручение невозможно без забора посылки (FR-ORD-122, сценарий 12).
 */
final class DeliveryRequiresPickupGuardTest extends TestCase
{
    #[Test]
    public function itBlocksDeliveryFromAccepted(): void
    {
        $record = $this->record(OrderStatus::Accepted);

        $this->expectException(OrderStatusTransitionNotAllowed::class);

        (new DeliveryRequiresPickupGuard())($this->guardEvent($record));
    }

    #[Test]
    public function itAllowsDeliveryFromPickedUp(): void
    {
        $record = $this->record(OrderStatus::PickedUp);

        (new DeliveryRequiresPickupGuard())($this->guardEvent($record));

        self::assertSame(OrderStatus::PickedUp, $record->status(), 'Guard не меняет статус.');
    }

    private function guardEvent(OrderRecord $record): GuardEvent
    {
        return new GuardEvent(
            $record,
            new Marking([$record->status()->value => 1]),
            new Transition('deliver', [$record->status()->value], [OrderStatus::Delivered->value]),
        );
    }

    private function record(OrderStatus $status): OrderRecord
    {
        $sender = new UserRecord(Uuid::v7(), 'courier@example.com', 'hash', 'Курьер', Role::Sender);
        $zone = new ZoneRecord(
            Uuid::v7(),
            'center',
            'Центр',
            ['type' => 'Polygon', 'coordinates' => [[[37.60, 55.74], [37.60, 55.78], [37.66, 55.78], [37.66, 55.74], [37.60, 55.74]]]],
            14900,
            'RUB',
        );

        $record = new OrderRecord(
            Uuid::v7(),
            'CRG-2026-000001',
            'trk_0123456789abcdef',
            $sender,
            $zone,
            'on_foot',
            null,
            ['district' => 'Тверской', 'street' => 'Тверская', 'house' => '1', 'coordinates' => ['latitude' => 55.7558, 'longitude' => 37.6173]],
            ['district' => 'Арбат', 'street' => 'Арбатская', 'house' => '2', 'coordinates' => ['latitude' => 55.75, 'longitude' => 37.6]],
            ['weight_grams' => 1000, 'dimensions' => ['length' => 30, 'width' => 20, 'height' => 10], 'declared_value' => null],
            19900,
            'RUB',
            ['lines' => []],
            '2.500',
            42,
            new \DateTimeImmutable(),
            $status,
        );

        return $record;
    }
}
