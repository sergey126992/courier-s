<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Voter;

use App\Domain\Identity\Role;
use App\Domain\Security\Permission;
use App\Domain\Security\Subject\ReportSubject;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Права на отчёты (FR-RPT-103…105).
 *
 * Отчёт — административный инструмент: остальным ролям он не раскрывается
 * и не фильтруется под роль.
 *
 * @extends Voter<string, ?ReportSubject>
 */
final class ReportVoter extends Voter
{
    use ResolvesActorTrait;

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (Permission::REPORT_VIEW !== $attribute) {
            return false;
        }

        return null === $subject || $subject instanceof ReportSubject;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->hasRole($token, Role::Admin);
    }
}
