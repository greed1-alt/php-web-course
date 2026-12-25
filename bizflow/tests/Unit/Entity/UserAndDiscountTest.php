<?php

/*
 * Что это: Unit-тест пользователя и скидки (ЛР 6).
 * Что делает: Роли пользователя, отсутствие hash пароля в сессии, применение скидки к сумме заказа.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Customer;
use App\Entity\Product;
use App\Entity\SalesOrder;
use App\Entity\User;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('authentication')]
#[Group('discounts')]
final class UserAndDiscountTest extends TestCase
{
    public function testEveryUserHasRoleUserAndUnknownRolesAreDropped(): void
    {
        $user = (new User())->setRoles(['ROLE_SALES', 'ROLE_SUPERHERO']);

        self::assertSame(['ROLE_SALES', 'ROLE_USER'], $user->getRoles());
    }

    public function testSerializedUserDoesNotContainPasswordHash(): void
    {
        $hash = '$2y$13$abcdefghijklmnopqrstuvABCDEFGHIJKLMNOPQRSTUVWXYZ012';
        $user = (new User())->setEmail('Gleb@Example.com')->setFullName('Глеб')->setPassword($hash);

        self::assertSame('gleb@example.com', $user->getUserIdentifier()); // email нормализуется
        self::assertStringNotContainsString($hash, serialize($user));
    }

    public function testDiscountIsAppliedToTotal(): void
    {
        $order = new SalesOrder((new Customer())->setName('К')->setEmail('k@example.com'));
        $order->addItem(new Product('Parsimony Team, 1 место', 'PT-1', 2000, 4500), 2); // 9000 копеек
        $order->applyDiscount(10);

        self::assertSame(9000, $order->getSubtotalCents());
        self::assertSame(900, $order->getDiscountCents());
        self::assertSame(8100, $order->getTotalCents());
    }

    /** Предел 30 % проверяет PricingService; сущность отсекает только бессмысленные значения. */
    public function testDiscountOutsideZeroToHundredRejected(): void
    {
        $order = new SalesOrder((new Customer())->setName('К')->setEmail('k@example.com'));

        $this->expectException(\InvalidArgumentException::class);
        $order->applyDiscount(101);
    }
}
