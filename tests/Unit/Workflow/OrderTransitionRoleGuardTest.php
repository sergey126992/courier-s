<?php

declare(strict_types=1);

namespace App\Tests\Unit\Workflow;

use App\Domain\Identity\Role;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\TransitionAuthor;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Workflow\Guard\OrderTransitionRoleGuard;
use App\Infrastructure\Workflow\OrderTransitionContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

/**
 * Guard прав на переход: матрица «переход × роль» и владение заказом (ЧТЗ 5.2).
 */
final class OrderTransitionRoleGuardTest extends TestCase
{
    private const string SENDER_ID = '01a20000-0000-7000-8000-000000000001';

    private const string OTHER_ID = '01a20000-0000-7000-8000-000000000002';

    #[Test]
    #[DataProvider('transitionRoles')]
    public function itChecksRoleForTransition(string $transition, Role $role, bool $allowed): void
    {
        $context = new OrderTransitionContext();
        $context->begin(new TransitionAuthor(self::SENDER_ID, $role), null, new \DateTimeImmutable());

        $event = $this->guardEvent($transition);
        (new OrderTransitionRoleGuard($context))($event);

        self::assertSame(!$allowed, $event->isBlocked(), $allowed ? 'Роль должна быть допущена.' : 'Роль не должна быть допущена.');

        $context->end();
    }

    /**
     * @return iterable<string, array{string, Role, bool}>
     */
    public static function transitionRoles(): iterable
    {
        yield 'диспетчер назначает' => ['assign', Role::Dispatcher, true];
        yield 'курьер назначает' => ['assign', Role::Courier, false];
        yield 'отправитель назначает' => ['assign', Role::Sender, false];
        yield 'админ назначает' => ['assign', Role::Admin, true];
        yield 'отправитель отменяет' => ['cancel', Role::Sender, true];
        yield 'курьер отменяет' => ['cancel', Role::Courier, false];
        yield 'диспетчер отменяет' => ['cancel', Role::Dispatcher, true];
        yield 'курьер принимает' => ['accept', Role::Courier, true];
        yield 'диспетчер принимает' => ['accept', Role::Dispatcher, false];
        yield 'курьер забирает' => ['pick_up', Role::Courier, true];
        yield 'курьер вручает' => ['deliver', Role::Courier, true];
        yield 'курьер фиксирует неудачу' => ['fail', Role::Courier, true];
        yield 'курьер закрывает' => ['close', Role::Courier, false];
        yield 'админ закрывает' => ['close', Role::Admin, true];
        yield 'диспетчер возвращает в работу' => ['reopen', Role::Dispatcher, true];
        yield 'отправитель возвращает в работу' => ['reopen', Role::Sender, false];
    }

    #[Test]
    public function itBlocksSenderForForeignOrder(): void
    {
        $context = new OrderTransitionContext();
        $context->begin(new TransitionAuthor(self::OTHER_ID, Role::Sender), null, new \DateTimeImmutable());

        $event = $this->guardEvent('cancel');
        (new OrderTransitionRoleGuard($context))($event);

        self::assertTrue($event->isBlocked(), 'Отправитель не может отменить чужой заказ.');
        $context->end();
    }

    #[Test]
    public function itBlocksTransitionWithoutContext(): void
    {
        $event = $this->guardEvent('assign');
        (new OrderTransitionRoleGuard(new OrderTransitionContext()))($event);

        self::assertTrue($event->isBlocked(), 'Переход без автора запрещён.');
    }

    private function guardEvent(string $transition): GuardEvent
    {
        return new GuardEvent(
            $this->record(),
            new Marking([OrderStatus::Created->value => 1]),
            new Transition($transition, [OrderStatus::Created->value], [OrderStatus::Cancelled->value]),
        );
    }

    private function record(): OrderRecord
    {
        $sender = new UserRecord(Uuid::fromString(self::SENDER_ID), 'owner@example.com', 'hash', 'Владелец', Role::Sender);
        $zone = new ZoneRecord(
            Uuid::v7(),
            'center',
            'Центр',
            ['type' => 'Polygon', 'coordinates' => [[[37.60, 55.74], [37.60, 55.78], [37.66, 55.78], [37.66, 55.74], [37.60, 55.74]]]],
            14900,
            'RUB',
        );

        return new OrderRecord(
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
        );
    }
}
