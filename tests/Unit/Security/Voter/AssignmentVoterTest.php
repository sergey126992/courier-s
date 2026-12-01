<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Domain\Identity\Role;
use App\Domain\Security\Permission;
use App\Infrastructure\Security\Voter\AssignmentVoter;
use App\Tests\Support\Security\AssignmentStub;
use App\Tests\Support\Security\VoterTokens;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Матрица «роль × право × объект» для назначений курьеров.
 */
final class AssignmentVoterTest extends TestCase
{
    private const string COURIER = 'courier-1';
    private const string OTHER_COURIER = 'courier-2';

    #[Test]
    #[DataProvider('viewCases')]
    public function itDecidesWhoSeesAssignments(?Role $role, string $actorId, string $courierId, bool $expected): void
    {
        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            $this->voter()->vote(
                $this->token($role, $actorId),
                new AssignmentStub($courierId),
                [Permission::ASSIGNMENT_VIEW],
            ),
        );
    }

    /**
     * @return iterable<string, array{?Role, string, string, bool}>
     */
    public static function viewCases(): iterable
    {
        yield 'гость' => [null, '', self::COURIER, false];
        yield 'отправитель' => [Role::Sender, 'sender-1', self::COURIER, false];
        yield 'курьер-владелец' => [Role::Courier, self::COURIER, self::COURIER, true];
        yield 'курьер-чужое' => [Role::Courier, self::OTHER_COURIER, self::COURIER, false];
        yield 'диспетчер' => [Role::Dispatcher, 'dispatcher-1', self::COURIER, true];
        yield 'администратор' => [Role::Admin, 'admin-1', self::COURIER, true];
    }

    #[Test]
    #[DataProvider('updateCases')]
    public function itDecidesWhoUpdatesAssignments(?Role $role, string $actorId, ?string $courierId, bool $expected): void
    {
        $subject = null === $courierId ? null : new AssignmentStub($courierId);

        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            $this->voter()->vote($this->token($role, $actorId), $subject, [Permission::ASSIGNMENT_UPDATE]),
        );
    }

    /**
     * @return iterable<string, array{?Role, string, ?string, bool}>
     */
    public static function updateCases(): iterable
    {
        yield 'гость' => [null, '', self::COURIER, false];
        yield 'отправитель' => [Role::Sender, 'sender-1', self::COURIER, false];
        yield 'курьер-владелец' => [Role::Courier, self::COURIER, self::COURIER, true];
        yield 'курьер-чужое' => [Role::Courier, self::OTHER_COURIER, self::COURIER, false];
        yield 'курьер без объекта' => [Role::Courier, self::COURIER, null, false];
        yield 'диспетчер назначает' => [Role::Dispatcher, 'dispatcher-1', null, true];
        yield 'диспетчер перераздаёт' => [Role::Dispatcher, 'dispatcher-1', self::COURIER, true];
        yield 'администратор' => [Role::Admin, 'admin-1', self::COURIER, true];
    }

    #[Test]
    public function itAbstainsOnForeignAttribute(): void
    {
        self::assertSame(
            Voter::ACCESS_ABSTAIN,
            $this->voter()->vote($this->token(Role::Admin, 'admin-1'), new AssignmentStub(self::COURIER), [Permission::ORDER_VIEW]),
        );
    }

    private function voter(): AssignmentVoter
    {
        return new AssignmentVoter();
    }

    private function token(?Role $role, string $actorId): \Symfony\Component\Security\Core\Authentication\Token\TokenInterface
    {
        return null === $role ? VoterTokens::guest() : VoterTokens::actor($actorId, $role);
    }
}
