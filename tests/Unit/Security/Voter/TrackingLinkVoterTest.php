<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Domain\Security\Permission;
use App\Infrastructure\Security\Voter\TrackingLinkVoter;
use App\Tests\Support\Security\TrackingLinkStub;
use App\Tests\Support\Security\VoterTokens;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Публичный трекинг: доступ даёт только корректная подпись.
 */
final class TrackingLinkVoterTest extends TestCase
{
    #[Test]
    public function itAllowsTrackingForValidSignature(): void
    {
        self::assertSame(
            Voter::ACCESS_GRANTED,
            (new TrackingLinkVoter())->vote(VoterTokens::guest(), new TrackingLinkStub('CR-123', true), [Permission::TRACKING_VIEW]),
        );
    }

    #[Test]
    public function itDeniesTrackingForInvalidSignature(): void
    {
        self::assertSame(
            Voter::ACCESS_DENIED,
            (new TrackingLinkVoter())->vote(VoterTokens::guest(), new TrackingLinkStub('CR-123', false), [Permission::TRACKING_VIEW]),
        );
    }

    #[Test]
    public function itAbstainsWithoutSubjectOrOnForeignAttribute(): void
    {
        $voter = new TrackingLinkVoter();

        self::assertSame(Voter::ACCESS_ABSTAIN, $voter->vote(VoterTokens::guest(), null, [Permission::TRACKING_VIEW]));
        self::assertSame(
            Voter::ACCESS_ABSTAIN,
            $voter->vote(VoterTokens::guest(), new TrackingLinkStub('CR-123', true), [Permission::ORDER_VIEW]),
        );
    }
}
