<?php

/*
 * Что это: Unit-тест прав на заказ (ЛР 6).
 * Что делает: Решения SalesOrderVoter для разных ролей, статусов и авторов заказа без базы данных.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Customer;
use App\Entity\OrderStatus;
use App\Entity\SalesOrder;
use App\Entity\User;
use App\Security\Voter\SalesOrderVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use PHPUnit\Framework\Attributes\Group;

/** Unit-тесты решений SalesOrderVoter: иерархия ролей настоящая, БД не нужна. */
#[Group('authorization')]
final class SalesOrderVoterTest extends TestCase
{
    private const int GRANTED = VoterInterface::ACCESS_GRANTED;
    private const int DENIED = VoterInterface::ACCESS_DENIED;

    /** @return iterable<string, array{list<string>, string, OrderStatus, int}> */
    public static function decisions(): iterable
    {
        yield 'USER не видит заказ' => [[], 'VIEW', OrderStatus::New, self::DENIED];
        yield 'SALES видит заказ' => [[User::ROLE_SALES], 'VIEW', OrderStatus::Completed, self::GRANTED];
        yield 'SALES не меняет статус' => [[User::ROLE_SALES], 'CHANGE_STATUS', OrderStatus::New, self::DENIED];
        yield 'SALES не удаляет' => [[User::ROLE_SALES], 'DELETE', OrderStatus::New, self::DENIED];
        yield 'MANAGER меняет статус нового' => [[User::ROLE_MANAGER], 'CHANGE_STATUS', OrderStatus::Paid, self::GRANTED];
        yield 'MANAGER не трогает выполненный' => [[User::ROLE_MANAGER], 'CHANGE_STATUS', OrderStatus::Completed, self::DENIED];
        yield 'MANAGER правит оплаченный' => [[User::ROLE_MANAGER], 'EDIT', OrderStatus::Paid, self::GRANTED];
        yield 'MANAGER не правит отменённый' => [[User::ROLE_MANAGER], 'EDIT', OrderStatus::Cancelled, self::DENIED];
        yield 'MANAGER удаляет новый' => [[User::ROLE_MANAGER], 'DELETE', OrderStatus::New, self::GRANTED];
        yield 'MANAGER не удаляет выполненный' => [[User::ROLE_MANAGER], 'DELETE', OrderStatus::Completed, self::DENIED];
        yield 'MANAGER не меняет статус отменённого' => [[User::ROLE_MANAGER], 'CHANGE_STATUS', OrderStatus::Cancelled, self::DENIED];
        yield 'MANAGER правит подтверждённый' => [[User::ROLE_MANAGER], 'EDIT', OrderStatus::Confirmed, self::GRANTED];
        yield 'MANAGER не правит заказ с выданным доступом' => [[User::ROLE_MANAGER], 'EDIT', OrderStatus::Shipped, self::DENIED];
        yield 'ADMIN удаляет выполненный' => [[User::ROLE_ADMIN], 'DELETE', OrderStatus::Completed, self::GRANTED];
    }

    /** @param list<string> $roles */
    #[DataProvider('decisions')]
    public function testDecision(array $roles, string $attribute, OrderStatus $status, int $expected): void
    {
        $user = $this->user($roles);
        $order = $this->order($status);

        self::assertSame($expected, $this->voter()->vote($this->token($user), $order, [$attribute]));
    }

    public function testSalesCanEditOnlyOwnNewOrder(): void
    {
        $author = $this->user([User::ROLE_SALES]);
        $other = $this->user([User::ROLE_SALES]);
        $own = new SalesOrder($this->customer(), OrderStatus::New, null, $author);
        $paid = new SalesOrder($this->customer(), OrderStatus::Paid, null, $author);

        self::assertSame(self::GRANTED, $this->voter()->vote($this->token($author), $own, ['EDIT']));
        self::assertSame(self::DENIED, $this->voter()->vote($this->token($other), $own, ['EDIT']));
        self::assertSame(self::DENIED, $this->voter()->vote($this->token($author), $paid, ['EDIT']));
    }

    /** ЛР 12: подтвердить (new → confirmed) может продавец — только свой новый заказ, руководитель — любой новый. */
    public function testConfirmRules(): void
    {
        $author = $this->user([User::ROLE_SALES]);
        $other = $this->user([User::ROLE_SALES]);
        $manager = $this->user([User::ROLE_MANAGER]);
        $own = new SalesOrder($this->customer(), OrderStatus::New, null, $author);
        $ownConfirmed = new SalesOrder($this->customer(), OrderStatus::Confirmed, null, $author);

        self::assertSame(self::GRANTED, $this->voter()->vote($this->token($author), $own, ['CONFIRM']));
        self::assertSame(self::DENIED, $this->voter()->vote($this->token($other), $own, ['CONFIRM']));
        self::assertSame(self::DENIED, $this->voter()->vote($this->token($author), $ownConfirmed, ['CONFIRM']));
        self::assertSame(self::GRANTED, $this->voter()->vote($this->token($manager), $own, ['CONFIRM']));
        self::assertSame(self::DENIED, $this->voter()->vote($this->token($this->user([])), $own, ['CONFIRM']));
    }

    public function testBlockedUserIsDenied(): void
    {
        $admin = $this->user([User::ROLE_ADMIN])->setActive(false);

        self::assertSame(self::DENIED, $this->voter()->vote($this->token($admin), $this->order(OrderStatus::New), ['VIEW']));
    }

    public function testGuestIsDenied(): void
    {
        self::assertSame(self::DENIED, $this->voter()->vote(new NullToken(), $this->order(OrderStatus::New), ['VIEW']));
    }

    public function testOtherAttributesAndSubjectsAbstain(): void
    {
        $token = $this->token($this->user([User::ROLE_ADMIN]));

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter()->vote($token, $this->order(OrderStatus::New), ['PUBLISH']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter()->vote($token, new \stdClass(), ['VIEW']));
    }

    private function voter(): SalesOrderVoter
    {
        $hierarchy = new RoleHierarchy([
            User::ROLE_SALES => [User::ROLE_USER],
            User::ROLE_MANAGER => [User::ROLE_SALES],
            User::ROLE_ADMIN => [User::ROLE_MANAGER],
        ]);
        $decisions = $this->createStub(AccessDecisionManagerInterface::class);
        $decisions->method('decide')->willReturnCallback(
            static fn (TokenInterface $token, array $attributes): bool => in_array($attributes[0], $hierarchy->getReachableRoleNames($token->getRoleNames()), true),
        );

        return new SalesOrderVoter($decisions);
    }

    /** @param list<string> $roles */
    private function user(array $roles): User
    {
        return (new User())->setEmail(uniqid('u', true) . '@parsimony.test')->setFullName('Тест')->setRoles($roles);
    }

    private function token(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private function customer(): Customer
    {
        return (new Customer())->setName('Клиент')->setEmail('client@example.com');
    }

    private function order(OrderStatus $status): SalesOrder
    {
        return new SalesOrder($this->customer(), $status);
    }
}
