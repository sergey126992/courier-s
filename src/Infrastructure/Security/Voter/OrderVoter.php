<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Voter;

use App\Domain\Identity\Role;
use App\Domain\Security\Permission;
use App\Domain\Security\Subject\OrderSubject;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Права на заказы (FR-IDN-307, раздел 6 ЧТЗ).
 *
 * Отправитель работает только со своими заказами. Диспетчер видит любой заказ
 * и выполняет операционные действия, но не отменяет чужой. Администратору
 * доступно всё. Курьер к заказам доступа не получает — он работает через
 * назначения.
 *
 * Ограничение «отмена только до забора» — правило домена: Voter проверяет
 * роль и владение, состояние заказа отсекает сам заказ.
 *
 * @extends Voter<string, ?OrderSubject>
 */
final class OrderVoter extends Voter
{
    use ResolvesActorTrait;

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!\in_array($attribute, [Permission::ORDER_VIEW, Permission::ORDER_VIEW_ANY, Permission::ORDER_CREATE, Permission::ORDER_CANCEL], true)) {
            return false;
        }

        return null === $subject || $subject instanceof OrderSubject;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return match ($attribute) {
            Permission::ORDER_CREATE => null === $subject && $this->hasRole($token, Role::Sender),
            Permission::ORDER_VIEW => $this->canView($token, $subject),
            Permission::ORDER_VIEW_ANY => null === $subject
                && ($this->hasRole($token, Role::Dispatcher) || $this->hasRole($token, Role::Admin)),
            Permission::ORDER_CANCEL => $this->canCancel($token, $subject),
            default => false,
        };
    }

    /**
     * Список заказов (subject = null) — по роли; карточка — по владению.
     */
    private function canView(TokenInterface $token, mixed $subject): bool
    {
        if ($subject instanceof OrderSubject) {
            return $this->isOwner($token, $subject->ownerId())
                || $this->hasRole($token, Role::Dispatcher)
                || $this->hasRole($token, Role::Admin);
        }

        return $this->hasRole($token, Role::Sender)
            || $this->hasRole($token, Role::Dispatcher)
            || $this->hasRole($token, Role::Admin);
    }

    /**
     * Отмена до забора: отправитель — только свой заказ, диспетчер и админ — любой.
     *
     * Состояние заказа здесь не проверяется: «отмена только до забора» —
     * доменное правило, его отсекает сам заказ (FR-ORD-124).
     */
    private function canCancel(TokenInterface $token, mixed $subject): bool
    {
        if (!$subject instanceof OrderSubject) {
            return $this->hasRole($token, Role::Admin);
        }

        return $this->isOwner($token, $subject->ownerId())
            || $this->hasRole($token, Role::Dispatcher)
            || $this->hasRole($token, Role::Admin);
    }
}
