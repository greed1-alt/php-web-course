# AI log — Лабораторная работа 5

**Инструмент:** Claude (Anthropic)
**Тема:** «Многофункциональный задачник Parsimony» — контур продаж: клиенты-организации, тарифы и услуги задачника, заказы подписок.
**Цель:** доменная модель Parsimony в Doctrine ORM: сущности, связи, миграции, тестовые данные, запросы, dashboard.

## 1. Запрос ИИ-агенту БД

> Ты - senior Symfony/Doctrine architect. Проанализируй сущности: Customer, Product, SalesOrder, OrderItem.
> Проверь: кардинальности; owning/inverse side; cascade; orphanRemoval; индексы; unique constraints; nullable;
> тип денежных полей. Особенно проверь, не приведет ли выбранная модель к: N+1; случайному удалению связанных
> объектов; потере истории цены товара в заказе. Предложи исправления до создания миграции.

### Ответ: модель и принятые решения

| Связь | Owning side (FK) | Inverse side | cascade / orphanRemoval | ON DELETE |
|---|---|---|---|---|
| Customer 1:N SalesOrder | `SalesOrder::$customer` (`customer_id`, NOT NULL) | `Customer::$orders` | нет | RESTRICT |
| SalesOrder 1:N OrderItem | `OrderItem::$order` (`order_id`, NOT NULL) | `SalesOrder::$items` | persist + orphanRemoval | CASCADE |
| Product 1:N OrderItem | `OrderItem::$product` (`product_id`, NOT NULL) | не нужна | нет | RESTRICT |

Риски, которые проверялись, и как они закрыты:

- **Случайное удаление.** `cascade: remove` на `Customer::$orders` удалил бы всю историю продаж вместе с клиентом,
  поэтому его нет; удалить клиента или товар, на которые ссылаются заказы, база не даст (RESTRICT).
  Товар не удаляется, а снимается с продажи полем `active`. Каскад есть только там, где он по смыслу нужен:
  позиции не существуют без заказа (`cascade: persist`, `orphanRemoval`, `ON DELETE CASCADE`).
- **Потеря истории цены.** Если считать сумму заказа по `Product::$priceCents`, изменение цены товара изменило бы
  все старые заказы. Поэтому в `OrderItem` хранится `unitPriceCents` — цена на момент заказа, она копируется
  в конструкторе. В фикстурах тариф PB-001 специально дорожает после оформления заказов.
- **N+1.** Обращение к `order.items` или `order.customer` в цикле шаблона даёт по запросу на каждый заказ.
  Списки загружаются с `JOIN ... addSelect` (fetch join): `findByCustomer`, `paginate`, `findWithItems`.
  Для пагинации с fetch join используется `Doctrine\ORM\Tools\Pagination\Paginator(fetchJoinCollection: true)`.
- **Деньги** — `INT` в копейках (`costCents`, `priceCents`, `unitPriceCents`), без FLOAT/DECIMAL-округлений в PHP.
- **Unique:** `uniq_customer_email`, `uniq_product_sku`; на уровне формы — `UniqueEntity` (ошибка 422 вместо 500).
- **Nullable:** NOT NULL у всех FK, name/email/sku/цен; nullable только phone, company, comment.
- **Индексы:** FK-индексы MySQL создаёт сам; добавлены `(status, created_at)` для отчётов по статусу и
  `(created_at)` для выборки за период. Индекс на `active` не нужен — два значения, низкая селективность.
- Имя `SalesOrder`, таблица `sales_order`: `ORDER` — зарезервированное слово SQL.

## 2. Запрос ИИ-агенту производительности

> Проанализируй Doctrine-запросы dashboard. Ищи: N+1; лишнюю hydration сущностей; запросы внутри циклов;
> неиспользуемые JOIN; отсутствующие индексы. Предложи QueryBuilder/DQL для: выручки; среднего заказа;
> top customers; top products. Не используй native SQL без необходимости.

### Ответ

Наивный вариант — загрузить все заказы и посчитать суммы в PHP — это hydration 50 заказов и 149 позиций
плюс по запросу на позиции каждого заказа. Вместо этого dashboard делает **5 агрегатных запросов** и получает
только числа (`getArrayResult` / `getSingleResult`), сущности заказов не создаются:

| Показатель | Метод | Способ |
|---|---|---|
| клиентов | `CustomerRepository::count([])` | `COUNT` |
| заказов | `SalesOrderRepository::count([])` | `COUNT` |
| выручка + средний заказ | `SalesOrderRepository::revenueSummary()` | **DQL**: `COUNT(DISTINCT o.id)`, `SUM(i.quantity * i.unitPriceCents)` одним запросом |
| top-5 клиентов | `CustomerRepository::findTopByRevenue()` | QueryBuilder, `GROUP BY` + `ORDER BY` по агрегату |
| top-5 товаров | `ProductRepository::findTopSellingProducts()` | QueryBuilder, arbitrary join `OrderItem WITH i.product = p` |

- Выручка и средний заказ считаются по статусам `paid` и `completed`; средний заказ = выручка / число таких
  заказов, целочисленное округление до копейки (`DashboardService::average`).
- В запросах нет неиспользуемых JOIN: в top-товарах заказ присоединяется только ради фильтра по статусу.
- Native SQL не понадобился.
- Запросов внутри циклов нет ни в сервисе, ни в шаблоне; EntityManager в шаблон не передаётся.

## 3. Результаты проверки

<!-- Вставь сюда реальный вывод своих команд -->
```
php bin/console doctrine:schema:validate
php bin/console doctrine:migrations:status
php bin/phpunit
```

## 4. Доработка под тему Parsimony

- `Product`: новые поля `seats` (INT NULL) и `billingPeriod` (VARCHAR(8), `enumType: BillingPeriod`);
  метод `getSeatPerMonthCents()`. Миграцию создаёт `make:migration`.
- Фикстуры: условия тарифов по артикулу (`PLANS`); случайные числа не затрагиваются, набор данных прежний.
- `SalesOrder::getSeatsTotal()` — сколько мест покрывает заказ; выводится на странице заказа.
- Тест: `tests/Unit/Entity/ProductPlanTest.php`.
