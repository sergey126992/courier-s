<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Domain\Identity\Role;
use App\Domain\Security\Permission;
use App\Infrastructure\Security\Voter\ReportVoter;
use App\Tests\Support\Security\ReportStub;
use App\Tests\Support\Security\VoterTokens;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Отчёты доступны только администратору.
 */
final class ReportVoterTest extends TestCase
{
    #[Test]
    #[DataProvider('roles')]
    public function itAllowsReportsOnlyForAdmin(?Role $role, bool $expected): void
    {
        $voter = new ReportVoter();
        $token = null === $role ? VoterTokens::guest() : VoterTokens::actor('user-1', $role);

        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            $voter->vote($token, new ReportStub(), [Permission::REPORT_VIEW]),
        );

        // Список без субъекта решается так же — по роли.
        self::assertSame(
            $expected ? Voter::ACCESS_GRANTED : Voter::ACCESS_DENIED,
            $voter->vote($token, null, [Permission::REPORT_VIEW]),
        );
    }

    /**
     * @return iterable<string, array{?Role, bool}>
     */
    public static function roles(): iterable
    {
        yield 'гость' => [null, false];
        yield 'отправитель' => [Role::Sender, false];
        yield 'курьер' => [Role::Courier, false];
        yield 'диспетчер' => [Role::Dispatcher, false];
        yield 'администратор' => [Role::Admin, true];
    }

    #[Test]
    public function itAbstainsOnForeignAttribute(): void
    {
        self::assertSame(
            Voter::ACCESS_ABSTAIN,
            (new ReportVoter())->vote(VoterTokens::actor('admin-1', Role::Admin), new ReportStub(), [Permission::ORDER_VIEW]),
        );
    }
}
