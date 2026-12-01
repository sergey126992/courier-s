<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Voter;

use App\Domain\Security\Permission;
use App\Domain\Security\Subject\TrackingLinkSubject;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Доступ к публичному трекингу по подписанной ссылке.
 *
 * Вход не нужен: право даёт корректная подпись со сроком действия. Ссылка
 * без субъекта или с неверной подписью доступа не даёт.
 *
 * @extends Voter<string, TrackingLinkSubject>
 */
final class TrackingLinkVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return Permission::TRACKING_VIEW === $attribute && $subject instanceof TrackingLinkSubject;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $subject->hasValidSignature();
    }
}
