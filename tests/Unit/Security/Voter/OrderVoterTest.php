<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Domain\Identity\Role;
use App\Domain\Security\Permission;
use App\Infrastructure\Security\Voter\OrderVoter;
use App\Tests\Support\Security\OrderStub;
use App\Tests\Support\Security\VoterTokens;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Матрица «роль × право × объект» для заказов.
 */
final class OrderVoterTest extends TestCase
{
    private const string OWNER = 'user-owner';
    private const string SUBJECT_OWNER = 'subject-owner';
    private const string ACTOR_OTHER = 'user-other';

    #[Test]
    #[DataProvider('viewCases')]
    public function itDecidesWhoSeesOrders(?Role $role, string $actorId, bool $owner, bool $expected): void
    {
        $subject = new OrderStub($owner ? $actorId : self::SUBJECT_OWNER);

        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            $this->voter()->vote($this->token($role, $actorId), $subject, [Permission::ORDER_VIEW]),
        );
    }

    /**
     * @return iterable<string, array{?Role, string, bool, bool}>
     */
    public static function viewCases(): iterable
    {
        yield 'гость' => [null, '', false, false];
        yield 'отправитель-владелец' => [Role::Sender, self::OWNER, true, true];
        yield 'отправитель-не-владелец' => [Role::Sender, self::OWNER, false, false];
        yield 'курьер' => [Role::Courier, self::ACTOR_OTHER, false, false];
        yield 'диспетчер' => [Role::Dispatcher, self::ACTOR_OTHER, false, true];
        yield 'администратор' => [Role::Admin, self::ACTOR_OTHER, false, true];
    }

    #[Test]
    #[DataProvider('listCases')]
    public function itDecidesWhoSeesTheList(?Role $role, bool $expected): void
    {
        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            $this->voter()->vote($this->token($role, self::OWNER), null, [Permission::ORDER_VIEW]),
        );
    }

    /**
     * @return iterable<string, array{?Role, bool}>
     */
    public static function listCases(): iterable
    {
        yield 'гость' => [null, false];
        yield 'отправитель' => [Role::Sender, true];
        yield 'курьер' => [Role::Courier, false];
        yield 'диспетчер' => [Role::Dispatcher, true];
        yield 'администратор' => [Role::Admin, true];
    }

    #[Test]
    #[DataProvider('cancelCases')]
    public function itDecidesWhoCancelsOrders(?Role $role, string $actorId, bool $owner, bool $expected): void
    {
        $subject = new OrderStub($owner ? $actorId : self::SUBJECT_OWNER);

        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            $this->voter()->vote($this->token($role, $actorId), $subject, [Permission::ORDER_CANCEL]),
        );
    }

    /**
     * @return iterable<string, array{?Role, string, bool, bool}>
     */
    public static function cancelCases(): iterable
    {
        yield 'гость' => [null, '', false, false];
        yield 'отправитель-владелец' => [Role::Sender, self::OWNER, true, true];
        yield 'отправитель-не-владелец' => [Role::Sender, self::OWNER, false, false];
        yield 'курьер' => [Role::Courier, self::ACTOR_OTHER, false, false];
        yield 'диспетчер отменяет чужой' => [Role::Dispatcher, self::ACTOR_OTHER, false, true];
        yield 'администратор' => [Role::Admin, self::ACTOR_OTHER, false, true];
    }

    #[Test]
    #[DataProvider('createCases')]
    public function itDecidesWhoCreatesOrders(?Role $role, bool $expected): void
    {
        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            $this->voter()->vote($this->token($role, self::OWNER), null, [Permission::ORDER_CREATE]),
        );
    }

    /**
     * @return iterable<string, array{?Role, bool}>
     */
    public static function createCases(): iterable
    {
        yield 'гость' => [null, false];
        yield 'отправитель' => [Role::Sender, true];
        yield 'курьер' => [Role::Courier, false];
        yield 'диспетчер' => [Role::Dispatcher, false];
        yield 'администратор' => [Role::Admin, false];
    }

    #[Test]
    public function itAbstainsOnForeignAttributeOrSubject(): void
    {
        $voter = $this->voter();
        $token = $this->token(Role::Admin, self::OWNER);

        self::assertSame(Voter::ACCESS_ABSTAIN, $voter->vote($token, new OrderStub(self::OWNER), [Permission::REPORT_VIEW]));
        self::assertSame(Voter::ACCESS_ABSTAIN, $voter->vote($token, new \stdClass(), [Permission::ORDER_VIEW]));
    }

    private function voter(): OrderVoter
    {
        return new OrderVoter();
    }

    private function token(?Role $role, string $actorId): \Symfony\Component\Security\Core\Authentication\Token\TokenInterface
    {
        return null === $role ? VoterTokens::guest() : VoterTokens::actor($actorId, $role);
    }
}
