<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Voter;

use App\Domain\Identity\Role;
use App\Domain\Security\Permission;
use App\Domain\Security\Subject\ProfileSubject;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Права на профиль (FR-IDN-307, FR-IDN-310).
 *
 * Свой профиль видит любой вошедший, чужой — только администратор. Менять
 * профиль может владелец и только ролью, которой это разрешено доменом.
 * Проверку подтверждения email Voter на себя не берёт: это доменное правило
 * с отдельным кодом EMAIL_NOT_VERIFIED.
 *
 * @extends Voter<string, ProfileSubject>
 */
final class ProfileVoter extends Voter
{
    use ResolvesActorTrait;

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!\in_array($attribute, [Permission::PROFILE_VIEW, Permission::PROFILE_EDIT], true)) {
            return false;
        }

        return $subject instanceof ProfileSubject;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return match ($attribute) {
            Permission::PROFILE_VIEW => $this->isOwner($token, $subject->ownerId())
                || $this->hasRole($token, Role::Admin),
            Permission::PROFILE_EDIT => $this->isOwner($token, $subject->ownerId())
                && ($this->hasRole($token, Role::Sender) || $this->hasRole($token, Role::Courier)),
            default => false,
        };
    }
}
