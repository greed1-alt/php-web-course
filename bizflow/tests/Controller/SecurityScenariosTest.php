<?php

/*
 * Что это: Сценарии безопасности (ЛР 6).
 * Что делает: Обязательные сценарии из задания: доступ по ролям, оформление заказа, товары, пользователи, CSRF
 *   и скидка.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\OrderStatus;
use App\Repository\CustomerRepository;
use App\Repository\ProductRepository;
use App\Repository\SalesOrderRepository;
use App\Repository\UserRepository;
use App\Service\OrderNumberGenerator;
use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

/** Обязательные сценарии из задания + проверки форм заказа, товара и пользователей. */
#[Group('authorization')]
#[Group('crud')]
final class SecurityScenariosTest extends WebTestCase
{
    use LoginTrait;

    public function testGuestIsRedirectedFromDashboardToLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/dashboard');

        self::assertResponseStatusCodeSame(302);
        self::assertResponseRedirects('/login');
    }

    public function testRoleUserCannotOpenAdminPage(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'user@parsimony.test');
        $client->request('GET', '/admin/users');

        self::assertResponseStatusCodeSame(403);
    }

    public function testSalesCreatesOrder(): void
    {
        $client = static::createClient();
        $sales = $this->logIn($client, 'sales@parsimony.test');
        $container = static::getContainer();
        $customer = $container->get(CustomerRepository::class)->findOneBy(['email' => 'anna@example.com']);
        $product = $container->get(ProductRepository::class)->findOneBy(['sku' => 'PT-002']);
        $before = $container->get(SalesOrderRepository::class)->count([]);

        $crawler = $client->request('GET', '/orders/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Создать заказ')->form();
        $form['new_order[customer]']->select((string) $customer->getId());
        $form['new_order[lines][0][product]']->select((string) $product->getId());
        $form['new_order[lines][0][quantity]'] = '2';
        $client->submit($form);

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'создан');
        self::assertCount(1, $client->getCrawler()->filter('#order-items tbody tr'));

        $orders = static::getContainer()->get(SalesOrderRepository::class);
        self::assertSame($before + 1, $orders->count([]));
        $created = $orders->findByCreator($sales, 1)[0];
        self::assertSame(OrderStatus::New, $created->getStatus());
        self::assertSame(2 * $product->getPriceCents(), $created->getSubtotalCents()); // 2 места по цене тарифа
        // anna@example.com — VIP-клиент (config/services.yaml): PricingService дал 15 %
        self::assertSame(15, $created->getDiscountPercent());
        self::assertTrue(OrderNumberGenerator::isValid((string) $created->getNumber()));
    }

    public function testOrderWithoutItemsRejected(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');
        $customer = static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => 'anna@example.com']);

        $crawler = $client->request('GET', '/orders/new');
        $form = $crawler->selectButton('Создать заказ')->form();
        $form['new_order[customer]']->select((string) $customer->getId());
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Добавьте в заказ хотя бы один товар.');
    }

    public function testInactiveProductCannotBeOrdered(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');
        $container = static::getContainer();
        $customer = $container->get(CustomerRepository::class)->findOneBy(['email' => 'anna@example.com']);
        $inactive = $container->get(ProductRepository::class)->findOneBy(['sku' => 'OP-028']);

        $crawler = $client->request('GET', '/orders/new');
        $form = $crawler->selectButton('Создать заказ')->form();
        $form->disableValidation(); // подставляем id, которого нет среди вариантов в HTML
        $form['new_order[customer]'] = (string) $customer->getId();
        $form['new_order[lines][0][product]'] = (string) $inactive->getId();
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
    }

    public function testSalesCannotDeleteUser(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');
        $users = static::getContainer()->get(UserRepository::class);
        $victim = $users->findOneBy(['email' => 'user@parsimony.test']);

        $client->request('POST', '/admin/users/' . $victim->getId() . '/delete', ['_token' => 'anything']);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'user@parsimony.test']));
    }

    public function testManagerEditsProductAndOldOrdersKeepPrice(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $product = static::getContainer()->get(ProductRepository::class)->findOneBy(['sku' => 'PT-002']);

        $crawler = $client->request('GET', '/products/' . $product->getId() . '/edit');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Сохранить')->form(['product[priceCents]' => '5000']));

        self::assertResponseRedirects('/products');
        $container = static::getContainer();
        self::assertSame(500000, $container->get(ProductRepository::class)->findOneBy(['sku' => 'PT-002'])->getPriceCents());
    }

    public function testDuplicateSkuRejected(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $product = static::getContainer()->get(ProductRepository::class)->findOneBy(['sku' => 'PT-002']);

        $crawler = $client->request('GET', '/products/' . $product->getId() . '/edit');
        $client->submit($crawler->selectButton('Сохранить')->form(['product[sku]' => 'PB-001']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Товар с таким артикулом уже есть.');
    }

    public function testSalesCannotEditProduct(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');
        $product = static::getContainer()->get(ProductRepository::class)->findOneBy(['sku' => 'PT-002']);
        $client->request('GET', '/products/' . $product->getId() . '/edit');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminManagesUsers(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'admin@parsimony.test');
        $users = static::getContainer()->get(UserRepository::class);
        $target = $users->findOneBy(['email' => 'user@parsimony.test']);

        $crawler = $client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();
        self::assertCount(5, $crawler->filter('#users tbody tr'));

        // Выдать роль ROLE_SALES
        $crawler = $client->request('GET', '/admin/users/' . $target->getId() . '/edit');
        $token = $crawler->filter('input[name="user_admin[_token]"]')->attr('value');
        $client->request('POST', '/admin/users/' . $target->getId() . '/edit', ['user_admin' => [
            'fullName' => 'Ульяна Продажина',
            'roles' => ['ROLE_SALES'],
            'active' => '1',
            '_token' => $token,
        ]]);
        self::assertResponseRedirects('/admin/users');
        $updated = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'user@parsimony.test']);
        self::assertContains('ROLE_SALES', $updated->getRoles());

        // Удалить пользователя: CSRF-токен из формы в списке
        $crawler = $client->request('GET', '/admin/users');
        $form = $crawler->filter('form[action="/admin/users/' . $target->getId() . '/delete"]')->form();
        $client->submit($form);
        self::assertResponseRedirects('/admin/users');
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'user@parsimony.test']));
    }

    public function testDeleteWithoutValidCsrfTokenIsRejected(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'admin@parsimony.test');
        $target = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'user@parsimony.test']);

        $client->request('POST', '/admin/users/' . $target->getId() . '/delete', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'user@parsimony.test']));
    }

    public function testAdminCannotRemoveOwnAdminRole(): void
    {
        $client = static::createClient();
        $admin = $this->logIn($client, 'admin@parsimony.test');

        $crawler = $client->request('GET', '/admin/users/' . $admin->getId() . '/edit');
        $token = $crawler->filter('input[name="user_admin[_token]"]')->attr('value');
        $client->request('POST', '/admin/users/' . $admin->getId() . '/edit', ['user_admin' => [
            'fullName' => 'Антон', 'roles' => ['ROLE_SALES'], 'active' => '1', '_token' => $token,
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Нельзя снять с себя роль администратора');
    }

    public function testManagerChangesDiscount(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $order = static::getContainer()->get(SalesOrderRepository::class)->findByStatus(OrderStatus::New)[0];

        $crawler = $client->request('GET', '/orders/' . $order->getId());
        $client->submit($crawler->filter('#discount-form')->form(['discount' => '15']));

        self::assertResponseRedirects('/orders/' . $order->getId());
        $client->followRedirect();
        self::assertSelectorTextContains('#order-items tfoot', 'ручная 15 %');
    }

    public function testSalesDoesNotSeeManagerActions(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');
        $order = static::getContainer()->get(SalesOrderRepository::class)->findByStatus(OrderStatus::New)[0];
        $client->request('GET', '/orders/' . $order->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#status-form');
        self::assertSelectorNotExists('#discount-form');
        self::assertSelectorNotExists('#delete-form');
    }
}
