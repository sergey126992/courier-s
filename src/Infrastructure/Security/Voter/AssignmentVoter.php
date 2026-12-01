<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Voter;

use App\Domain\Identity\Role;
use App\Domain\Security\Permission;
use App\Domain\Security\Subject\AssignmentSubject;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Права на назначения курьеров (FR-IDN-307, раздел 6 ЧТЗ).
 *
 * Курьер видит и ведёт только свои назначения. Диспетчер видит все и выполняет
 * назначение и перераздачу. Администратору доступно всё. Отправитель назначений
 * не видит: для него чужое назначение неотличимо от несуществующего.
 *
 * @extends Voter<string, ?AssignmentSubject>
 */
final class AssignmentVoter extends Voter
{
    use ResolvesActorTrait;

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!\in_array($attribute, [Permission::ASSIGNMENT_VIEW, Permission::ASSIGNMENT_UPDATE, Permission::TRACKING_POINT_CREATE, Permission::ASSIGNMENT_STAGE_UPDATE], true)) {
            return false;
        }

        return null === $subject || $subject instanceof AssignmentSubject;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return match ($attribute) {
            Permission::ASSIGNMENT_VIEW => $this->canView($token, $subject),
            Permission::ASSIGNMENT_UPDATE => $this->canUpdate($token, $subject),
            Permission::TRACKING_POINT_CREATE => $this->canRecordPoints($token, $subject),
            Permission::ASSIGNMENT_STAGE_UPDATE => $this->canRecordPoints($token, $subject),
            default => false,
        };
    }

    /**
     * Список назначений — курьеру, диспетчеру и администратору; карточка —
     * диспетчеру, администратору и курьеру-владельцу.
     */
    private function canView(TokenInterface $token, mixed $subject): bool
    {
        if (!$subject instanceof AssignmentSubject) {
            return $this->hasRole($token, Role::Courier)
                || $this->hasRole($token, Role::Dispatcher)
                || $this->hasRole($token, Role::Admin);
        }

        return $this->hasRole($token, Role::Dispatcher)
            || $this->hasRole($token, Role::Admin)
            || ($this->hasRole($token, Role::Courier) && $this->isOwner($token, $subject->courierId()));
    }

    /**
     * Геоточки пишет только курьер своего назначения (FR-TRK-101).
     *
     * Диспетчер видит трекинг, но не двигает курьера; администратору действие
     * доступно для разбора инцидентов.
     */
    private function canRecordPoints(TokenInterface $token, mixed $subject): bool
    {
        if (!$subject instanceof AssignmentSubject) {
            return false;
        }

        if ($this->hasRole($token, Role::Admin)) {
            return true;
        }

        return $this->hasRole($token, Role::Courier) && $this->isOwner($token, $subject->courierId());
    }

    /**
     * Действия по назначению: курьер — только по своим, диспетчер — назначение
     * и перераздача, администратор — всё.
     */
    private function canUpdate(TokenInterface $token, mixed $subject): bool
    {
        if ($this->hasRole($token, Role::Dispatcher) || $this->hasRole($token, Role::Admin)) {
            return true;
        }

        if (!$subject instanceof AssignmentSubject) {
            return false;
        }

        return $this->hasRole($token, Role::Courier) && $this->isOwner($token, $subject->courierId());
    }
}
