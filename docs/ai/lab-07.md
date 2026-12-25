# AI log — Лабораторная работа 7

**Инструмент:** Claude (Anthropic)
**Тема:** «Многофункциональный задачник Parsimony» — контур продаж: клиенты-организации, тарифы и услуги задачника, заказы подписок.
**Цель:** вынести бизнес-правила из контроллеров в сервисы, внедрять зависимости через конструктор (autowiring),
сделать скидки набором политик и ввести правила переходов статусов заказа.

## 1. Запрос ИИ-агенту рефакторинга

> Ты - software architect. Проанализируй src/Controller. Найди: бизнес-логику; расчеты; изменение статусов;
> прямое использование EntityManager; дублирующиеся правила. Предложи рефакторинг в application/domain services.
> Ограничения: контроллер должен принимать HTTP request, делегировать работу сервису, формировать HTTP response.
> Не создавай God Service.

### Ответ: что найдено в контроллерах ЛР 6

| Где | Что не так | Что сделано |
|---|---|---|
| `ProductController::new/edit` | `EntityManager` прямо в контроллере: `persist()`, `flush()` | `ProductService::create/update` |
| `ProductController::checkSkuIsFree` | правило «артикул уникален» — бизнес-правило, а не HTTP | `ProductService::isSkuTaken()`; контроллер только ставит ошибку у поля формы |
| `OrderController::changeStatus` | любой статус в любой: можно вернуть выполненный заказ в «Новый» | правила переходов в `OrderStatus::allowedTransitions()`, проверка в `OrderService::changeStatus()` |
| `OrderController::changeDiscount` | предел скидки 50 % записан и в контроллере, и в сущности (`SalesOrder::MAX_DISCOUNT`) | один параметр `business.max_discount: 30`, предел применяет `PricingService` |
| скидки | только ручная скидка менеджера, правил нет | `DiscountPolicyInterface` и три политики |
| номер заказа | клиенту показывается внутренний `id` (видно, сколько всего заказов) | `OrderNumberGenerator`: `PRS-2026-7KQ4MZ` |
| `CustomerController`, `RegistrationController` | `new Customer()`, `new User()` | оставлено: это сущности для форм, а не сервисы |
| `DashboardService` | уже сервис, работает через репозитории | оставлен как есть |

Разделение ответственности, чтобы не получился God Service:

| Сервис | Отвечает за | Зависит от |
|---|---|---|
| `OrderService` | оформить заказ, сменить статус, ручная скидка, удалить | `EntityManagerInterface`, `PricingService`, `OrderNumberGenerator` |
| `PricingService` | сумма скидок по правилам и предел | список политик (тег), параметр `business.max_discount` |
| `RegularDiscountPolicy`, `VolumeDiscountPolicy`, `VipCustomerDiscountPolicy` | одно правило скидки каждая | ничего / параметры из `services.yaml` |
| `OrderNumberGenerator` | номер заказа | `Randomizer` (необязательный) |
| `ProductService` | изменение каталога | `ProductRepository`, `EntityManagerInterface` |
| `DashboardService` | показатели панели | три репозитория |

## 2. Запрос ИИ-ревьюеру

> Проверь dependency graph сервисов. Найди: циклические зависимости; service locator anti-pattern;
> скрытые зависимости; создание сервисов через new; избыточное использование EntityManager;
> слишком большие сервисы. Предложи минимальный рефакторинг.

### Ответ

```
OrderController ──► OrderService ──► PricingService ──► DiscountPolicyInterface × 3 (по тегу)
       │                 ├─────────► OrderNumberGenerator
       │                 └─────────► EntityManagerInterface
       └──────────► PricingService (только чтобы показать предел скидки)
ProductController ─► ProductService ──► ProductRepository, EntityManagerInterface
HomeController ───► DashboardService ─► Customer/SalesOrder/ProductRepository
```

| Проверка | Результат |
|---|---|
| циклические зависимости | нет: граф идёт сверху вниз, политики ничего не знают о `PricingService` |
| service locator | нет: `ContainerInterface` никуда не внедряется, `$this->container->get()` не используется |
| скрытые зависимости | были: предел 50 % «зашит» в сущность. Теперь он — параметр конструктора `PricingService` |
| `new` для сервисов | в контроллерах нет. `new OrderNumberGenerator(...)` есть только в фикстурах — там нужен фиксированный seed |
| `EntityManager` | только в `OrderService` и `ProductService`; контроллеры его больше не получают |
| размер сервисов | самый большой — `OrderService`, 4 публичных метода; расчёт скидок вынесен из него в `PricingService` |

Минимальный рефакторинг, принятый по итогам ревью:
1. `ProductController` больше не получает `EntityManagerInterface`.
2. Скидка считается только в `PricingService`; сущность хранит итог и проверяет лишь 0–100 %.
3. Скалярные аргументы (`$maxDiscountPercent`, `$vipEmails`, `$percent`) заданы явно в `config/services.yaml`,
   а не константами внутри классов — их видно в `debug:container`.

## 3. Тесты

- `tests/Unit/Service/OrderServiceTest.php` — 6 разрешённых и 30 запрещённых переходов (DataProvider),
  отдельно `completed → new` и `cancelled → paid`. `EntityManagerInterface` — **mock**: при разрешённом
  переходе `flush()` вызывается ровно один раз, при запрещённом — ни разу.
- `tests/Unit/Service/PricingServiceTest.php` — политики заменены **stub'ами** (`createStub`): проверяется
  только сумма и предел 30 %.
- `tests/Unit/Service/Discount/*PolicyTest.php` — каждая политика отдельно, без заглушек.
- `tests/Unit/Service/OrderNumberGeneratorTest.php` — формат и повторяемость с seed.
- `tests/Controller/OrderStatusFlowTest.php` — смена статуса через страницу заказа, запрещённый переход.
- `tests/Integration/ServiceWiringTest.php` — параметр и политики действительно попали в контейнер.

## 4. Результаты проверки

<!-- Вставь сюда реальный вывод своих команд -->
```
php bin/console lint:yaml config --parse-tags
php bin/console debug:container            (сохранить в docs/lab07-container.txt)
php bin/console debug:container PricingService
php bin/phpunit
```
