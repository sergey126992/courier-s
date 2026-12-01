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
 * Право на предварительный расчёт (ЧТЗ «Расчёт стоимости и ETA», раздел 9).
 *
 * Расчёт доступен только роли «отправитель» и только по своему профилю:
 * курьер, диспетчер, администратор и гость получают отказ по роли.
 * Неподтверждённый email — отдельное доменное правило со своим кодом
 * EMAIL_NOT_VERIFIED, поэтому Voter его не проверяет.
 *
 * @extends Voter<string, ProfileSubject>
 */
final class EstimateVoter extends Voter
{
    use ResolvesActorTrait;

    protected function supports(string $attribute, mixed $subject): bool
    {
        return Permission::ESTIMATE_CREATE === $attribute && $subject instanceof ProfileSubject;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->hasRole($token, Role::Sender) && $this->isOwner($token, $subject->ownerId());
    }
}
