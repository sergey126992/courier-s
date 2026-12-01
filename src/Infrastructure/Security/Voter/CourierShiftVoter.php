<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Voter;

use App\Domain\Identity\Role;
use App\Domain\Security\Permission;
use App\Domain\Security\Subject\ShiftSubject;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Права на смены курьера (FR-DSP-105, FR-IDN-307).
 *
 * Курьер открывает и закрывает только свою смену; администратор — любую.
 * Чужая смена прячется за 404: для курьера она неотличима от несуществующей.
 *
 * @extends Voter<string, ?ShiftSubject>
 */
final class CourierShiftVoter extends Voter
{
    use ResolvesActorTrait;

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!\in_array($attribute, [Permission::SHIFT_MANAGE, Permission::COURIER_LOCATION_UPDATE], true)) {
            return false;
        }

        return null === $subject || $subject instanceof ShiftSubject;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        // Heartbeat позиции — действие курьера; субъект не нужен (FR-TRK-113).
        if (Permission::COURIER_LOCATION_UPDATE === $attribute) {
            return $this->hasRole($token, Role::Courier) || $this->hasRole($token, Role::Admin);
        }

        if ($this->hasRole($token, Role::Admin)) {
            return true;
        }

        if (!$this->hasRole($token, Role::Courier)) {
            return false;
        }

        if (!$subject instanceof ShiftSubject) {
            return true;
        }

        return $this->isOwner($token, $subject->courierId());
    }
}
