<?php

/*
 * Что это: Сквозной тест финальной демонстрации (ЛР 12).
 * Что делает: Проходит все 18 шагов: продавец, клиент, заказ, скидка, подтверждение, руководитель, dashboard,
 *   симулятор, картинка, API, админ.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\OrderStatus;
use App\Entity\SalesOrder;
use App\Repository\CustomerRepository;
use App\Repository\MediaRepository;
use App\Repository\ProductRepository;
use App\Repository\SalesOrderRepository;
use App\Service\DashboardService;
use App\Tests\Support\ImageFactory;
use App\Tests\Support\LoginTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Финальный сценарий демонстрации ЛР 12 — все 18 шагов подряд, как их выполняет человек в браузере.
 * Ядро не перезапускается между запросами (disableReboot): хранилище изображений в тестах — в памяти.
 */
#[Group('final-scenario')]
#[Group('crud')]
final class FinalScenarioTest extends WebTestCase
{
    use LoginTrait;

    public function testDemoScenario(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $container = static::getContainer();
        $paidBefore = $container->get(SalesOrderRepository::class)->countByStatus()['paid'];
        $revenueBefore = $container->get(DashboardService::class)->summary()['revenueCents'];

        // 1. Войти как SALES
        $this->logIn($client, 'sales@parsimony.test');

        // 2. Создать клиента
        $crawler = $client->request('GET', '/customers/new');
        $client->submit($crawler->selectButton('Сохранить')->form([
            'customer[name]' => 'Глеб Ярош',
            'customer[email]' => 'gleb.final@example.com',
            'customer[company]' => 'ООО «Итоговый проект»',
        ]));
        self::assertResponseRedirects();
        $customer = $container->get(CustomerRepository::class)->findOneBy(['email' => 'gleb.final@example.com']);
        self::assertNotNull($customer);

        // 3–4. Создать заказ с двумя товарами
        $business = $this->product('PB-001');
        $gantt = $this->product('GA-005');
        $crawler = $client->request('GET', '/orders/new');
        $form = $crawler->selectButton('Создать заказ')->form();
        $form['new_order[customer]']->select((string) $customer->getId());
        $form['new_order[lines][0][product]']->select((string) $business->getId());
        $form['new_order[lines][0][quantity]'] = '1';
        $form['new_order[lines][1][product]']->select((string) $gantt->getId());
        $form['new_order[lines][1][quantity]'] = '1';
        $client->submit($form);
        self::assertResponseRedirects();
        $order = $this->lastOrderOf($customer->getId());
        self::assertCount(2, $order->getItems());
        self::assertSame(0, $order->getDiscountPercent()); // 10 мест, клиент новый — скидок нет

        // 5. Применить скидку: ещё один Business → 20 мест → «Объём» 5 %, затем «Пересчитать скидку»
        $crawler = $client->request('GET', '/orders/' . $order->getId());
        $client->submit($crawler->filter('#add-item-form')->form(['product' => (string) $business->getId(), 'quantity' => '1']));
        $crawler = $client->followRedirect();
        $client->submit($crawler->filter('#recalculate-form')->form());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Скидка пересчитана: 5 %');

        // 6. Итог заказа: (2 × Business + Ганта) − 5 %
        $order = $container->get(SalesOrderRepository::class)->find($order->getId());
        $subtotal = 2 * $business->getPriceCents() + $gantt->getPriceCents();
        self::assertSame($subtotal, $order->getSubtotalCents());
        self::assertSame($subtotal - SalesOrder::discountCents($subtotal, 5), $order->getTotalCents());
        self::assertSelectorTextContains('#order-items tfoot', 'Скидка 5 %');

        // 7. Подтвердить заказ (продавец, свой новый заказ)
        $crawler = $client->request('GET', '/orders/' . $order->getId());
        $client->submit($crawler->filter('#confirm-form')->form());
        self::assertSame(OrderStatus::Confirmed, $this->reload($order)->getStatus());

        // 8–9. Войти как MANAGER и изменить статус: confirmed → paid
        $this->logIn($client, 'manager@parsimony.test');
        $crawler = $client->request('GET', '/orders/' . $order->getId());
        $client->submit($crawler->filter('#status-form')->form(['status' => 'paid']));
        self::assertSame(OrderStatus::Paid, $this->reload($order)->getStatus());
        self::assertCount(2, $this->reload($order)->getStatusChanges()); // история: подтверждён, оплачен

        // 10–11. Dashboard: заказ попал в показатели
        $client->request('GET', '/dashboard?period=all');
        self::assertResponseIsSuccessful();
        $summary = $container->get(DashboardService::class)->summary();
        self::assertSame($paidBefore + 1, $summary['ordersByStatus'][2]['count']); // порядок статусов: new, confirmed, paid…
        self::assertSame($revenueBefore + $order->getTotalCents(), $summary['revenueCents']);

        // 12–13. Симулятор скидки: два сценария
        $client->request('GET', '/management/discount-simulator?volume=100&price=1000&cost=600&discount=10');
        self::assertSelectorTextContains('#compensation', '134 шт.');

        // 14. Загрузить изображение товара
        $crawler = $client->request('GET', '/products/' . $gantt->getId());
        $token = $crawler->filter('input[name="media_upload[_token]"]')->attr('value');
        $client->request('POST', '/products/' . $gantt->getId() . '/media', ['media_upload' => ['_token' => $token]], [
            'media_upload' => ['file' => new UploadedFile(ImageFactory::jpeg(800, 600), 'gantt.jpg', null, null, true)],
        ]);
        self::assertResponseRedirects('/products/' . $gantt->getId());
        self::assertCount(1, $container->get(MediaRepository::class)->findForProduct($gantt));

        // 15. Получить заказ через REST API
        $client->jsonRequest('GET', '/api/orders/' . $order->getId());
        self::assertResponseIsSuccessful();
        $json = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertSame('paid', $json['status']);
        self::assertSame($order->getNumber(), $json['number']);

        // 16. OpenAPI-документация
        $client->request('GET', '/api/doc.json');
        self::assertResponseIsSuccessful();

        // 17–18. Войти как ADMIN и открыть управление пользователями
        $this->logIn($client, 'admin@parsimony.test');
        $client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();
    }

    private function product(string $sku): \App\Entity\Product
    {
        return static::getContainer()->get(ProductRepository::class)->findOneBy(['sku' => $sku]);
    }

    private function lastOrderOf(int $customerId): SalesOrder
    {
        return static::getContainer()->get(SalesOrderRepository::class)->findOneBy(['customer' => $customerId], ['id' => 'DESC']);
    }

    private function reload(SalesOrder $order): SalesOrder
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->refresh($order);

        return $order;
    }
}
