<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dispatch;

use App\Domain\Dispatch\CourierProfile;
use App\Domain\Dispatch\Exception\CourierInactive;
use App\Domain\Dispatch\Exception\CourierProfileMissing;
use App\Domain\Dispatch\Exception\CourierShiftAlreadyOpen;
use App\Domain\Dispatch\Exception\CourierShiftNotOpen;
use App\Domain\Dispatch\Exception\CourierShiftOverlap;
use App\Domain\Dispatch\Exception\InvalidShiftPeriod;
use App\Domain\Dispatch\Exception\ShiftHasActiveAssignment;
use App\Domain\Dispatch\Shift;
use App\Domain\Dispatch\ShiftRules;
use App\Domain\Identity\TransportType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Правила смен курьера (FR-DSP-102…106).
 *
 * Проверяется именно домен: сценарий передаёт профиль, существующие смены
 * и признак активного назначения, поэтому тест не требует базы.
 */
final class ShiftRulesTest extends TestCase
{
    private ShiftRules $rules;

    protected function setUp(): void
    {
        $this->rules = new ShiftRules();
    }

    #[Test]
    public function itRejectsShiftWithoutCourierProfile(): void
    {
        $this->expectException(CourierProfileMissing::class);

        $this->rules->assertCanOpen(null, $this->shift('shift-1', '-10 minutes'), [], $this->now());
    }

    #[Test]
    public function itRejectsInactiveCourier(): void
    {
        $this->expectException(CourierInactive::class);

        $this->rules->assertCanOpen($this->profile(isActive: false), $this->shift('shift-1', '-10 minutes'), [], $this->now());
    }

    #[Test]
    public function itRejectsSameShiftOpenedTwice(): void
    {
        $existing = $this->shift('shift-1', '-1 hour');

        $this->expectException(CourierShiftAlreadyOpen::class);

        $this->rules->assertCanOpen($this->profile(), $this->shift('shift-2', '-10 minutes'), [$existing], $this->now());
    }

    #[Test]
    public function itRejectsShiftStartingInTheFuture(): void
    {
        $this->expectException(InvalidShiftPeriod::class);

        $this->rules->assertCanOpen($this->profile(), $this->shift('shift-1', '+10 minutes'), [], $this->now());
    }

    #[Test]
    public function itRejectsShiftOverlappingClosedShift(): void
    {
        $closed = new Shift('shift-1', 'courier-1', $this->now()->modify('-3 hours'), null, $this->now()->modify('-2 hours'));

        $this->expectException(CourierShiftOverlap::class);

        $this->rules->assertCanOpen($this->profile(), $this->shift('shift-2', '-150 minutes'), [$closed], $this->now());
    }

    #[Test]
    public function itAcceptsShiftStartingAfterClosedShift(): void
    {
        $closed = new Shift('shift-1', 'courier-1', $this->now()->modify('-3 hours'), null, $this->now()->modify('-2 hours'));

        $this->rules->assertCanOpen($this->profile(), $this->shift('shift-2', '-1 hour'), [$closed], $this->now());

        self::assertTrue(true, 'Смена после закрытой смены допустима');
    }

    #[Test]
    public function itRejectsClosingNotOpenShift(): void
    {
        $closed = new Shift('shift-1', 'courier-1', $this->now()->modify('-3 hours'), null, $this->now()->modify('-2 hours'));

        $this->expectException(CourierShiftNotOpen::class);

        $this->rules->assertCanClose($closed, false);
    }

    #[Test]
    public function itRejectsClosingShiftWithActiveAssignment(): void
    {
        $this->expectException(ShiftHasActiveAssignment::class);

        $this->rules->assertCanClose($this->shift('shift-1', '-1 hour'), true);
    }

    #[Test]
    public function itRejectsZeroLengthPeriod(): void
    {
        $startedAt = $this->now();
        $shift = new Shift('shift-1', 'courier-1', $startedAt, null);

        $this->expectException(InvalidShiftPeriod::class);

        $shift->close($startedAt);
    }

    private function shift(string $id, string $startedAt): Shift
    {
        return new Shift($id, 'courier-1', $this->now()->modify($startedAt), null);
    }

    private function profile(bool $isActive = true): CourierProfile
    {
        return new CourierProfile('courier-1', 'Курьер', TransportType::OnFoot, null, $isActive);
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-03-02 12:00:00');
    }
}
