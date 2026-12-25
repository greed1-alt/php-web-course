<?php

/*
 * Что это: Тестовые данные Doctrine (с ЛР 5).
 * Что делает: Создаёт 20 клиентов, 30 тарифов, модулей и услуг и 50 заказов; данные одинаковы при каждой
 *   загрузке (фиксированный seed).
 */

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\BillingPeriod;
use App\Entity\Customer;
use App\Entity\OrderStatus;
use App\Entity\Product;
use App\Entity\SalesOrder;
use App\Service\OrderNumberGenerator;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Воспроизводимые тестовые данные: 20 клиентов, 30 товаров, 50 заказов, 149 позиций.
 * Заказы оформлены пользователями sales@ и manager@ (UserFixtures загружаются раньше).
 * Генератор случайных чисел с фиксированным seed и фиксированная базовая дата дают
 * одинаковый набор данных при каждой загрузке.
 */
final class AppFixtures extends Fixture implements DependentFixtureInterface
{
    public const int SEED = 2026;
    public const string BASE_DATE = '2026-11-01 12:00:00';

    /** Последние два клиента остаются без заказов. */
    public const int CUSTOMERS_WITHOUT_ORDERS = 2;

    /** @var list<array{string, string, ?string, ?string}> имя, email, телефон, компания */
    private const array CUSTOMERS = [
        ['Иван Иванов', 'ivan@example.com', '+7 900 111-11-11', 'ООО «Вектор»'],
        ['Пётр Петров', 'petr@example.com', '+7 900 222-22-22', 'ИП Петров'],
        ['Анна Сидорова', 'anna@example.com', null, 'АО «Север»'],
        ['Мария Кузнецова', 'maria@example.com', '+7 900 444-44-44', null],
        ['Олег Смирнов', 'oleg@example.com', null, null],
        ['Елена Попова', 'elena@example.com', '+7 900 666-66-66', 'ООО «Лотос»'],
        ['Дмитрий Волков', 'dmitry@example.com', null, 'ООО «Волков и партнёры»'],
        ['Ольга Морозова', 'olga@example.com', '+7 900 888-88-88', null],
        ['Сергей Новиков', 'sergey@example.com', null, 'ООО «Новтех»'],
        ['Татьяна Фёдорова', 'tatiana@example.com', '+7 901 000-00-10', null],
        ['Борис Орлов', 'boris@example.com', null, 'ООО «Орион»'],
        ['Вера Лебедева', 'vera@example.com', '+7 901 000-00-12', null],
        ['Григорий Соколов', 'grigory@example.com', null, 'ИП Соколов'],
        ['Ксения Павлова', 'ksenia@example.com', '+7 901 000-00-14', 'ООО «Павлова Дизайн»'],
        ['Максим Егоров', 'maxim@example.com', null, null],
        ['Николай Козлов', 'nikolay@example.com', '+7 901 000-00-16', 'ООО «Козлов Строй»'],
        ['Юлия Никитина', 'yulia@example.com', null, null],
        ['Роман Захаров', 'roman@example.com', '+7 901 000-00-18', 'ООО «Ромашка»'],
        ['Артём Белов', 'artem@example.com', null, null],
        ['Светлана Кравец', 'svetlana@example.com', '+7 901 000-00-20', null],
    ];

    /**
     * Товары отдела продаж Parsimony: тарифы задачника, модули и услуги.
     *
     * @var list<array{string, string, int, int}> название, артикул, себестоимость и цена в рублях
     */
    private const array PRODUCTS = [
        ['Parsimony Business — 10 мест на год', 'PB-001', 6500, 10000],
        ['Parsimony Team — 1 место на год', 'PT-002', 2800, 4500],
        ['Parsimony Enterprise — 50 мест на год', 'PE-003', 24000, 32000],
        ['Parsimony Enterprise — 200 мест на год', 'PE-004', 71000, 89000],
        ['Модуль «Диаграмма Ганта»', 'GA-005', 4600, 7000],
        ['Модуль «Учёт рабочего времени»', 'TT-006', 6000, 9000],
        ['Модуль «Канбан-доски Pro»', 'KB-007', 10500, 15000],
        ['Хранилище вложений +100 ГБ на год', 'ST-008', 6200, 8500],
        ['Интеграция с календарями', 'IC-009', 4100, 6000],
        ['Интеграция с системами контроля версий', 'IV-010', 16000, 21000],
        ['Интеграция с мессенджерами', 'IM-011', 2200, 3500],
        ['Единый вход SSO (SAML)', 'SS-012', 36000, 45000],
        ['Parsimony Personal — 1 месяц', 'PP-013', 550, 900],
        ['Внедрение: настройка рабочего пространства', 'ON-014', 30000, 38000],
        ['Обучение: вебинар для команды, 1 час', 'TR-015', 600, 1200],
        ['Шаблон проекта из библиотеки', 'TP-016', 250, 600],
        ['Метки и фильтры Pro', 'TG-017', 400, 800],
        ['Отчёт о загрузке команды', 'RP-018', 700, 1500],
        ['Автоматизации: 1000 запусков в месяц', 'AU-019', 7800, 11000],
        ['Резервное копирование и экспорт', 'BK-020', 6900, 9500],
        ['Мобильный офлайн-режим', 'MB-021', 2900, 4300],
        ['Расширенный SLA поддержки', 'SL-022', 9800, 13500],
        ['Архив задач без ограничений', 'AR-023', 900, 1600],
        ['Аналитика продуктивности команды', 'AN-024', 8200, 12000],
        ['Консультация по процессам, 4 часа', 'CS-025', 14500, 21000],
        ['Миграция задач из другого сервиса', 'MG-026', 12000, 18000],
        ['Гостевой доступ для подрядчиков', 'GU-027', 1700, 2900],
        ['Коробочная версия (on-premise)', 'OP-028', 52000, 64000],   // сняты с продажи:
        ['Синхронизация с устаревшим почтовым сервером', 'SY-029', 6000, 8000],
        ['Десктоп-клиент для старых версий Windows', 'DW-030', 1100, 1900],
    ];

    private const int INACTIVE_PRODUCTS = 3;

    /** Условия тарифов и модулей: артикул => [мест, период]. Остальное — разовые услуги. */
    private const array PLANS = [
        'PB-001' => [10, BillingPeriod::Year],
        'PT-002' => [1, BillingPeriod::Year],
        'PE-003' => [50, BillingPeriod::Year],
        'PE-004' => [200, BillingPeriod::Year],
        'PP-013' => [1, BillingPeriod::Month],
        'GA-005' => [null, BillingPeriod::Year],
        'TT-006' => [null, BillingPeriod::Year],
        'KB-007' => [null, BillingPeriod::Year],
        'ST-008' => [null, BillingPeriod::Year],
        'AU-019' => [null, BillingPeriod::Month],
        'AN-024' => [null, BillingPeriod::Year],
    ];

    /**
     * Веса статусов: выполненных заказов больше всего. Размер и порядок пула те же, что в ЛР 5–6
     * (поменялись только 5-й и 9-й элементы), поэтому клиенты, даты и позиции заказов прежние.
     */
    private const array STATUS_POOL = [
        OrderStatus::Completed, OrderStatus::Completed, OrderStatus::Completed, OrderStatus::Completed,
        OrderStatus::Shipped, OrderStatus::Paid, OrderStatus::Paid, OrderStatus::New, OrderStatus::Confirmed,
        OrderStatus::Cancelled,
    ];

    private const int ORDERS = 50;

    public function getDependencies(): array
    {
        return [UserFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $authors = [
            $this->getReference('user:sales@parsimony.test', User::class),
            $this->getReference('user:manager@parsimony.test', User::class),
        ];
        $random = new Randomizer(new Mt19937(self::SEED));
        // Номерам — свой генератор с другим seed, чтобы не сдвинуть последовательность основного
        $numbers = new OrderNumberGenerator(new Randomizer(new Mt19937(self::SEED + 1)));
        $base = new \DateTimeImmutable(self::BASE_DATE);

        $customers = [];
        foreach (self::CUSTOMERS as $i => [$name, $email, $phone, $company]) {
            $customer = (new Customer())
                ->setName($name)
                ->setEmail($email)
                ->setPhone($phone)
                ->setCompany($company)
                ->setCreatedAt($base->modify(sprintf('-%d days', 400 - $i * 5)));
            $manager->persist($customer);
            $customers[] = $customer;
        }

        $products = [];
        foreach (self::PRODUCTS as $i => [$name, $sku, $costRub, $priceRub]) {
            $active = $i < count(self::PRODUCTS) - self::INACTIVE_PRODUCTS;
            [$seats, $period] = self::PLANS[$sku] ?? [null, BillingPeriod::OneTime];
            $product = new Product($name, $sku, $costRub * 100, $priceRub * 100, $active, $base->modify('-365 days'), $seats, $period);
            $manager->persist($product);
            $products[] = $product;
        }
        $forSale = array_values(array_filter($products, static fn (Product $p) => $p->isActive()));
        $buyers = array_slice($customers, 0, count($customers) - self::CUSTOMERS_WITHOUT_ORDERS);

        for ($n = 0; $n < self::ORDERS; ++$n) {
            // первые 18 заказов — по одному каждому покупателю, остальные случайно
            $customer = $n < count($buyers) ? $buyers[$n] : $buyers[$random->getInt(0, count($buyers) - 1)];
            $status = self::STATUS_POOL[$random->getInt(0, count(self::STATUS_POOL) - 1)];
            $createdAt = $base->modify(sprintf('-%d days -%d hours', $random->getInt(0, 179), $random->getInt(0, 23)));

            $order = new SalesOrder($customer, $status, $createdAt, $authors[$n % 4 === 3 ? 1 : 0]);
            $order->assignNumber($numbers->generate($createdAt));
            // Каждый 6-й заказ со скидкой 10 %, каждый 4-й — 5 %: ручная скидка, она же итоговая
            // (это история, правила PricingService к старым заказам не применяются).
            $discount = $n % 6 === 0 ? 10 : ($n % 4 === 0 ? 5 : 0);
            $order->changeManualDiscount($discount);
            $order->applyDiscount($discount);
            foreach ($random->pickArrayKeys($forSale, 2 + $n % 3) as $key) { // 2–4 разных товара
                $order->addItem($forSale[$key], $random->getInt(1, 5));
            }
            $manager->persist($order); // позиции сохранятся через cascade persist
        }

        // Демонстрация истории цены: товар подорожал после того, как заказы были оформлены.
        // В старых позициях остаётся прежняя цена unitPriceCents.
        $products[0]->changePrice(11000 * 100); // тариф PB-001 подорожал: было 10 000 ₽, стало 11 000 ₽

        $manager->flush();
    }
}
