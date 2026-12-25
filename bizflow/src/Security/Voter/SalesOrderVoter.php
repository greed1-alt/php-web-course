<?php

/*
 * Что это: Права на конкретный заказ.
 * Что делает: Решает, можно ли смотреть, править, подтверждать, менять статус и удалять заказ — по роли,
 *   статусу и автору.
 */

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\OrderStatus;
use App\Entity\SalesOrder;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Права на конкретный заказ: решение зависит не только от роли, но и от состояния заказа и его автора.
 *
 * | Право          | Кому разрешено                                                              |
 * |----------------|-----------------------------------------------------------------------------|
 * | VIEW           | ROLE_SALES и выше                                                           |
 * | EDIT           | ROLE_MANAGER — заказы new/confirmed/paid; ROLE_SALES — только свои в статусе new |
 * | CHANGE_STATUS  | ROLE_MANAGER — пока из статуса есть переходы (не completed и не cancelled)    |
 * | DELETE         | ROLE_MANAGER — только new и cancelled                                       |
 * | CONFIRM        | new → confirmed: ROLE_SALES — свой заказ, ROLE_MANAGER — любой (ЛР 12)       |
 * | всё            | ROLE_ADMIN                                                                  |
 *
 * @extends Voter<string, SalesOrder>
 */
final class SalesOrderVoter extends Voter
{
    public const string VIEW = 'VIEW';
    public const string EDIT = 'EDIT';
    public const string CHANGE_STATUS = 'CHANGE_STATUS';
    public const string DELETE = 'DELETE';
    public const string CONFIRM = 'CONFIRM';

    public function __construct(private readonly AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EDIT, self::CHANGE_STATUS, self::DELETE, self::CONFIRM], true)
            && $subject instanceof SalesOrder;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$user->isActive()) {
            return false; // гость или отключённый пользователь
        }
        if ($this->hasRole($token, User::ROLE_ADMIN)) {
            return true;
        }

        /** @var SalesOrder $order */
        $order = $subject;
        $status = $order->getStatus();
        $isManager = $this->hasRole($token, User::ROLE_MANAGER);

        return match ($attribute) {
            self::VIEW => $this->hasRole($token, User::ROLE_SALES),
            self::EDIT => ($isManager && in_array($status, [OrderStatus::New, OrderStatus::Confirmed, OrderStatus::Paid], true))
                || ($this->hasRole($token, User::ROLE_SALES) && $status === OrderStatus::New && $order->getCreatedBy() === $user),
            self::CHANGE_STATUS => $isManager && !$status->isFinal(), // какой именно переход разрешён, решает OrderService
            self::DELETE => $isManager && in_array($status, [OrderStatus::New, OrderStatus::Cancelled], true),
            self::CONFIRM => $status === OrderStatus::New
                && ($isManager || ($this->hasRole($token, User::ROLE_SALES) && $order->getCreatedBy() === $user)),
            default => false,
        };
    }

    /** Проверка роли с учётом иерархии ROLE_ADMIN > ROLE_MANAGER > ROLE_SALES > ROLE_USER. */
    private function hasRole(TokenInterface $token, string $role): bool
    {
        return $this->decisions->decide($token, [$role]);
    }
}
