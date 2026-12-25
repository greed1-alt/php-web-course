<?php

/*
 * Что это: Тест смены статуса со страницы заказа (ЛР 7).
 * Что делает: В форме только разрешённые статусы, разрешённый переход проходит, запрещённый — нет.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\OrderStatus;
use App\Entity\SalesOrder;
use App\Repository\SalesOrderRepository;
use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

/** Смена статуса через страницу заказа: контроллер только передаёт запрос в OrderService. */
#[Group('order-transitions')]
final class OrderStatusFlowTest extends WebTestCase
{
    use LoginTrait;

    public function testFormOffersOnlyAllowedTransitions(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $order = $this->newOrder();

        $crawler = $client->request('GET', '/orders/' . $order->getId());
        $options = $crawler->filter('#status option')->each(static fn ($o) => $o->attr('value'));

        self::assertSame(['confirmed', 'cancelled'], $options);
    }

    public function testAllowedTransition(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $order = $this->newOrder();

        $this->postStatus($client, $order, OrderStatus::Confirmed);

        self::assertResponseRedirects('/orders/' . $order->getId());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Подтверждён');
        self::assertSame(OrderStatus::Confirmed, $this->reload($order)->getStatus());
    }

    public function testForbiddenTransitionIsBlocked(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $order = $this->newOrder();

        $this->postStatus($client, $order, OrderStatus::Completed); // new → completed пропускает шаги

        self::assertResponseRedirects('/orders/' . $order->getId());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Нельзя перевести заказ');
        self::assertSame(OrderStatus::New, $this->reload($order)->getStatus());
    }

    public function testFixtureOrdersHaveNumbers(): void
    {
        static::createClient();
        foreach (static::getContainer()->get(SalesOrderRepository::class)->findAll() as $order) {
            self::assertMatchesRegularExpression('/^PRS-\d{4}-[A-Z2-9]{6}$/', (string) $order->getNumber());
        }
    }

    private function newOrder(): SalesOrder
    {
        return static::getContainer()->get(SalesOrderRepository::class)->findByStatus(OrderStatus::New)[0];
    }

    private function reload(SalesOrder $order): SalesOrder
    {
        return static::getContainer()->get(SalesOrderRepository::class)->find($order->getId());
    }

    private function postStatus(KernelBrowser $client, SalesOrder $order, OrderStatus $status): void
    {
        $crawler = $client->request('GET', '/orders/' . $order->getId());
        $token = $crawler->filter('#status-form input[name="_token"]')->attr('value');
        // отправляем запрос напрямую, а не через форму: в select нет запрещённого варианта
        $client->request('POST', '/orders/' . $order->getId() . '/status', ['status' => $status->value, '_token' => $token]);
    }
}
