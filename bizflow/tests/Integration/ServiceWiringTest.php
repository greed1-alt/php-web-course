<?php

/*
 * Что это: Тест сборки контейнера (ЛР 7).
 * Что делает: Проверяет, что параметр 30 % и все три правила скидок действительно попали в PricingService.
 */

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\SalesOrder;
use App\Repository\CustomerRepository;
use App\Repository\ProductRepository;
use App\Service\PricingService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use PHPUnit\Framework\Attributes\Group;

/** Контейнер собран правильно: параметр business.max_discount и все три политики попали в PricingService. */
#[Group('discounts')]
final class ServiceWiringTest extends KernelTestCase
{
    public function testMaxDiscountParameterIsInjected(): void
    {
        self::bootKernel();

        self::assertSame(30, static::getContainer()->getParameter('business.max_discount'));
        self::assertSame(30, static::getContainer()->get(PricingService::class)->maxDiscountPercent());
    }

    public function testPoliciesAreCollectedByTag(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $business = $container->get(ProductRepository::class)->findOneBy(['sku' => 'PB-001']);

        // ivan@example.com — постоянный клиент (3 оплаченных заказа в фикстурах), 2 × Business = 20 мест
        $regular = new SalesOrder($container->get(CustomerRepository::class)->findOneBy(['email' => 'ivan@example.com']));
        $regular->addItem($business, 2);
        $labels = array_map(static fn ($d) => $d->label, $container->get(PricingService::class)->quote($regular)->applied);
        self::assertContains('Постоянный клиент', $labels);
        self::assertContains('Объём: от 20 мест', $labels);

        // anna@example.com — VIP из config/services.yaml
        $vip = new SalesOrder($container->get(CustomerRepository::class)->findOneBy(['email' => 'anna@example.com']));
        $vip->addItem($business, 1);
        self::assertSame(15, $container->get(PricingService::class)->quote($vip)->discountPercent);
    }
}
