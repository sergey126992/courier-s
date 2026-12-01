<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Domain\Identity\Role;
use App\Domain\Security\Permission;
use App\Infrastructure\Security\Voter\ProfileVoter;
use App\Tests\Support\Security\ProfileStub;
use App\Tests\Support\Security\VoterTokens;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Профиль: свой — видит любой вошедший, чужой — только администратор.
 */
final class ProfileVoterTest extends TestCase
{
    private const string OWNER = 'user-owner';

    #[Test]
    #[DataProvider('viewCases')]
    public function itDecidesWhoSeesProfile(?Role $role, string $actorId, string $ownerId, bool $expected): void
    {
        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            (new ProfileVoter())->vote($this->token($role, $actorId), new ProfileStub($ownerId), [Permission::PROFILE_VIEW]),
        );
    }

    /**
     * @return iterable<string, array{?Role, string, string, bool}>
     */
    public static function viewCases(): iterable
    {
        yield 'гость' => [null, '', self::OWNER, false];
        yield 'отправитель-владелец' => [Role::Sender, self::OWNER, self::OWNER, true];
        yield 'отправитель-чужой' => [Role::Sender, 'other', self::OWNER, false];
        yield 'курьер-владелец' => [Role::Courier, self::OWNER, self::OWNER, true];
        yield 'курьер-чужой' => [Role::Courier, 'other', self::OWNER, false];
        yield 'диспетчер-чужой' => [Role::Dispatcher, 'other', self::OWNER, false];
        yield 'администратор-чужой' => [Role::Admin, 'admin-1', self::OWNER, true];
    }

    #[Test]
    #[DataProvider('editCases')]
    public function itDecidesWhoEditsProfile(?Role $role, string $actorId, string $ownerId, bool $expected): void
    {
        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            (new ProfileVoter())->vote($this->token($role, $actorId), new ProfileStub($ownerId), [Permission::PROFILE_EDIT]),
        );
    }

    /**
     * @return iterable<string, array{?Role, string, string, bool}>
     */
    public static function editCases(): iterable
    {
        yield 'гость' => [null, '', self::OWNER, false];
        yield 'отправитель свой' => [Role::Sender, self::OWNER, self::OWNER, true];
        yield 'отправитель чужой' => [Role::Sender, 'other', self::OWNER, false];
        yield 'курьер свой' => [Role::Courier, self::OWNER, self::OWNER, true];
        yield 'курьер чужой' => [Role::Courier, 'other', self::OWNER, false];
        yield 'диспетчер свой' => [Role::Dispatcher, self::OWNER, self::OWNER, false];
        yield 'администратор чужой' => [Role::Admin, 'admin-1', self::OWNER, false];
    }

    #[Test]
    public function itAbstainsWithoutProfileSubject(): void
    {
        self::assertSame(
            Voter::ACCESS_ABSTAIN,
            (new ProfileVoter())->vote(VoterTokens::actor(self::OWNER, Role::Sender), null, [Permission::PROFILE_VIEW]),
        );
    }

    private function token(?Role $role, string $actorId): TokenInterface
    {
        return null === $role ? VoterTokens::guest() : VoterTokens::actor($actorId, $role);
    }
}
