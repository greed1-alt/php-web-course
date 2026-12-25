# AI log — Лабораторная работа 12

**Инструмент:** Claude (Anthropic). Роли агентов выполнялись последовательно в одной сессии: каждый агент получал
свой запрос из задания и результат предыдущего шага.
**Тема:** «Многофункциональный задачник Parsimony» — контур продаж (в заданиях — BizFlow).
**Цель:** довести проект до законченного MVP и проверить его командой агентов.

Порядок работы: Product Analyst → Software Architect → Database Engineer → Backend Developer (по задачам) →
QA Engineer → Security Engineer → DevOps Engineer → Code Reviewer → исправления → повторное ревью.

---

## 1. Product Analyst

> Ты - product analyst системы BizFlow. Прочитай текущий README и существующий код проекта. Сравни фактическую
> функциональность с требованиями итоговой лабораторной работы. Создай gap analysis: REQUIREMENT, IMPLEMENTED,
> PARTIALLY IMPLEMENTED, NOT IMPLEMENTED, BLOCKER. Не пиши код.

### Gap analysis (состояние после ЛР 11)

| Требование | Статус | Комментарий |
|---|---|---|
| аутентификация, пользователи, 4 роли | IMPLEMENTED | ЛР 6 |
| клиенты: просмотр, создание, изменение, поиск, история заказов | IMPLEMENTED | ЛР 4–5 |
| клиенты: фильтрация | PARTIALLY | есть поиск и сортировка, фильтра по признаку нет |
| товары: просмотр, создание, изменение, активность, себестоимость, цена | IMPLEMENTED | ЛР 5–6 |
| товары: изображение | IMPLEMENTED | ЛР 9 |
| заказы: создание, позиции при создании, скидки, статусы, просмотр, фильтрация | IMPLEMENTED | ЛР 6–7 |
| заказы: добавление позиций в созданный заказ | NOT IMPLEMENTED | позиции задаются только в форме создания |
| заказы: перерасчёт | PARTIALLY | скидка считается при создании и при ручной скидке, отдельного пересчёта нет |
| заказы: история | NOT IMPLEMENTED | есть только `createdAt`/`updatedAt` |
| 6 статусов NEW…CANCELLED | IMPLEMENTED | ЛР 7 |
| Subtotal, Discount, Revenue | IMPLEMENTED | `SalesOrder` |
| Cost, Gross Profit, Gross Margin, случай Revenue = 0 | NOT IMPLEMENTED | **BLOCKER**: себестоимость не сохраняется в позиции — прибыль старых заказов «поплывёт» при изменении себестоимости товара |
| dashboard: выручка, заказы, средний заказ, клиенты, топ-5 | IMPLEMENTED | ЛР 5 |
| dashboard: прибыль, маржа, новые клиенты, заказы по статусам | NOT IMPLEMENTED | |
| фильтр dashboard: 7/30/90 | IMPLEMENTED | |
| фильтр dashboard: произвольный период | NOT IMPLEMENTED | |
| `/management/discount-simulator`, `ProfitabilityService` | NOT IMPLEMENTED | |
| авторизация: «просмотр управленческой аналитики» | NOT IMPLEMENTED | раздела ещё нет |
| REST API, OpenAPI, Nelmio, FOSRest | IMPLEMENTED | ЛР 8, 10 |
| медиа: upload, thumbnail, просмотр, удаление, Flysystem | IMPLEMENTED | ЛР 9 |
| тесты 10 / 10 / 20 | PARTIALLY | unit и functional — с запасом, integration — 10 (на границе) |
| группы тестов | NOT IMPLEMENTED | тесты разложены по каталогам, групп PHPUnit нет |
| `composer check` | NOT IMPLEMENTED | |
| финальный README, `lab-12.md`, `final-review.md` | NOT IMPLEMENTED | |
| финальный сценарий: шаг 7 «подтвердить заказ» под SALES | **BLOCKER** | менять статус может только ROLE_MANAGER |

## 2. Software Architect

> Ты - software architect. На основании gap analysis и текущей кодовой базы предложи минимальный план завершения
> проекта. Не перестраивай уже работающую архитектуру без необходимости. Раздели работу на небольшие независимые
> задачи. Для каждой задачи укажи: файлы; зависимости; тесты; риски.

| # | Задача | Файлы | Зависит от | Тесты | Риски |
|---|---|---|---|---|---|
| T1 | себестоимость на момент заказа | `OrderItem` (+`unitCostCents`), миграция | — | integration: себестоимость не меняется | старые заказы получат себестоимость на момент миграции (0) — пересоздать фикстуры |
| T2 | `ProfitabilityService`: прибыль, маржа, сценарии, компенсация | `src/Service/ProfitabilityService.php`, `Profitability/*` | T1 | unit (≥10 проверок) | деление на 0, округление — считать в копейках |
| T3 | симулятор скидки | `ManagementController`, шаблон, `security.yaml` (`^/management`) | T2 | functional: расчёт, 422, 403 | разбор «4 500,50» |
| T4 | dashboard: прибыль, маржа, новые клиенты, статусы, свой период | `DashboardService`, репозитории (+`$until`), `HomeController`, шаблон | T1, T2 | integration: SQL = PHP; functional | не сломать сигнатуры — новый параметр необязательный |
| T5 | заказ: добавить позицию, пересчёт, подтверждение продавцом | `OrderService`, `OrderController`, `SalesOrderVoter` (`CONFIRM`) | — | unit + functional | не ослабить матрицу прав ЛР 6: отдельное право CONFIRM вместо расширения CHANGE_STATUS |
| T6 | история статусов | `OrderStatusChange`, `SalesOrder`, `OrderService::changeStatus(…, $by)` | T5 | unit + integration | `$by` необязательный — старые вызовы и тесты не меняются |
| T7 | фильтр клиентов | `CustomerRepository::search(…, $filter)`, форма | — | integration | JOIN дублирует клиентов → EXISTS |
| T8 | группы тестов, `composer check`, сквозной тест сценария | тесты, `bin/check.php` | T1–T7 | `FinalScenarioTest` | `composer audit` может упасть из-за внешних пакетов |
| T9 | README, AI-логи | `README.md`, `docs/ai/*` | всё | — | — |

## 3. Database Engineer

> Ты - database engineer. Проверь Doctrine entities, migrations и repository queries. Особенно проверь: constraints;
> foreign keys; indexes; money representation; historical order price; N+1; aggregation queries dashboard.
> Не изменяй БД до составления отчета.

| Тема | Состояние | Рекомендация |
|---|---|---|
| деньги | INT в копейках везде (`priceCents`, `costCents`, `unitPriceCents`); скидка — целые проценты | оставить |
| историческая цена | `OrderItem::unitPriceCents` — копия цены на момент заказа | ок |
| историческая себестоимость | **нет**: прибыль считалась бы по текущей себестоимости товара | `order_item.unit_cost_cents INT NOT NULL DEFAULT 0` (T1) |
| constraints | уникальны `customer.email`, `product.sku`, `sales_order.number`, `media.storage_key` | ок |
| foreign keys | `order_item → sales_order ON DELETE CASCADE`; `sales_order.created_by`, `media.uploaded_by` → `SET NULL` | для истории: `order_status_change.order_id ON DELETE CASCADE`, `changed_by SET NULL` |
| индексы | `(status, created_at)`, `(created_at)` у заказов, `checksum` у media | для истории — `(order_id, changed_at)` |
| N+1 | списки заказов грузят клиента и позиции JOIN'ом, API — ещё и товары | ок |
| агрегаты dashboard | выручка, топ-5 — `SUM`/`GROUP BY` в БД | себестоимость — в том же запросе, что выручка; статусы — один `GROUP BY status`; граница `< :until` для своего периода |
| фильтр «без заказов» | — | `NOT EXISTS`, а не `LEFT JOIN … IS NULL` с дублями |

Изменения БД после отчёта: `order_item.unit_cost_cents`, таблица `order_status_change` — через `make:migration`.

## 4. Backend Developer

> Ты - senior Symfony developer. Выполняй только одну задачу из утвержденного архитектурного плана за раз.
> После каждой задачи: 1. покажи измененные файлы; 2. запусти относящиеся к задаче тесты; 3. исправь ошибки;
> 4. остановись. Не вноси несвязанные изменения.

| Задача | Изменённые файлы | Тесты задачи | Результат у ИИ |
|---|---|---|---|
| T1 | `Entity/OrderItem.php` | `OrderWorkflowIntegrationTest::testItemKeepsCostAfterProductCostChange` | синтаксис ок; интеграционный — запустить в проекте |
| T2 | `Service/ProfitabilityService.php`, `Service/Profitability/{OrderEconomics,Scenario,DiscountSimulation}.php` | `ProfitabilityServiceTest` (18 проверок) | **прогнаны на PHP 8.3 — все прошли** (упрощённый запускальщик без PHPUnit) |
| T3 | `Controller/ManagementController.php`, `templates/management/discount_simulator.html.twig`, `security.yaml`, меню | `DiscountSimulatorTest` | запустить в проекте |
| T4 | `Service/DashboardService.php`, 3 репозитория, `HomeController.php`, `templates/dashboard/index.html.twig` | `DashboardPeriodTest` (прогнан — ок), `DashboardIntegrationTest`, `DashboardManagementTest` | |
| T5 | `Service/OrderService.php`, `Controller/OrderController.php`, `Security/Voter/SalesOrderVoter.php`, `templates/order/show.html.twig` | `OrderServiceTest` (прогнан — ок) | |
| T6 | `Entity/OrderStatusChange.php`, `Entity/SalesOrder.php`, `OrderService`, API-контроллер заказов | `OrderServiceTest::testStatusChangeIsRecordedInHistory` (ок), `OrderWorkflowIntegrationTest` | |
| T7 | `Repository/CustomerRepository.php`, `CustomerController.php`, `templates/customer/_filters.html.twig` | `OrderWorkflowIntegrationTest::testCustomerFilters` | ошибка найдена при ревью шага: `SELECT 1` в подзапросе DQL — заменено на `SELECT o1.id` |
| T8 | `#[Group]` во всех тестах, `bin/check.php`, `tests/Controller/FinalScenarioTest.php`, матрица прав | весь набор | `bin/check.php` проверен вне проекта: печатает сводку, при ошибках — код 1 |

## 5. QA Engineer

> Ты - QA automation engineer. Построй requirements-to-tests matrix. Для каждого обязательного требования итоговой
> работы должен существовать хотя бы один способ автоматической проверки или четкий manual check. Найди требования
> без проверки. После этого создай недостающие PHPUnit functional/unit tests.

| Требование | Проверка |
|---|---|
| вход, выход, блокировка, регистрация | `AuthenticationTest` |
| права (7 операций + аналитика) × 5 ролей | `AuthorizationMatrixTest` (40 ячеек), `SalesOrderVoterTest` (в т. ч. `testConfirmRules`) |
| клиенты CRUD, поиск, фильтр, история заказов | `CustomerControllerTest`, `CustomerFormTest`, `testCustomerFilters` |
| товары: создание, изменение, активность, себестоимость | `SecurityScenariosTest`, `DashboardAndProductTest`, `ProductPlanTest` |
| заказ: создание, позиции, пересчёт, скидки, номер | `SecurityScenariosTest::testSalesCreatesOrder`, `OrderServiceTest`, `PricingServiceTest`, политики |
| переходы статусов (6 разрешённых, 30 запрещённых) | `OrderServiceTest`, `OrderStatusFlowTest`, `OrderApiTest` |
| история заказа | `OrderServiceTest`, `OrderWorkflowIntegrationTest` |
| Revenue, Cost, Gross Profit, Gross Margin, Revenue = 0 | `ProfitabilityServiceTest`, `DashboardIntegrationTest::testFuturePeriodIsEmptyAndMarginUndefined` |
| dashboard: все показатели и периоды | `DashboardIntegrationTest`, `DashboardPeriodTest`, `DashboardManagementTest` |
| discount simulator | `DiscountSimulatorTest`, `ProfitabilityServiceTest::testRequiredVolumeKeepsGrossProfit` |
| REST API, ошибки, валидация | `tests/Api/*` (46 тестов) |
| OpenAPI | `AccessAndProductApiTest::testOpenApiDocumentIsPublic` |
| upload, thumbnail, удаление, Flysystem | `MediaUploadTest`, `MediaStorageTest`, `ImageInspectorTest`, `ThumbnailGeneratorTest` |
| `/health` | `HealthTest`, `HealthControllerTest` |
| финальный сценарий (18 шагов) | `FinalScenarioTest::testDemoScenario` |
| Swagger UI открывается в браузере | **manual**: `/api/doc` после входа |
| страница ошибки в prod без trace | **manual**: README ЛР 11, шаг 3 |
| Nginx: `/.env` и `/vendor/…` → 404 | **manual**: команда `curl` в README ЛР 11 (нужен сервер) |

Требования без проверки до этого шага: прибыль и маржа, симулятор, свой период dashboard, история, фильтр клиентов,
аналитика в матрице прав, сквозной сценарий — тесты для них созданы (см. таблицу).

## 6. Security Engineer

> Ты - application security engineer. Проведи security review итогового проекта. Обязательно проверь: SQL injection;
> XSS; CSRF; authentication; authorization; IDOR; file upload; mass assignment; session handling; error disclosure;
> secrets; API validation; broken access control. Для каждой найденной проблемы: severity; file; scenario; fix;
> verification test.

| # | Severity | Файл | Сценарий | Исправление | Тест |
|---|---|---|---|---|---|
| S1 | High | `templates/order/show.html.twig` (до ЛР 12) | себестоимость и прибыль показаны бы любому продавцу | блок «Экономика заказа» и прибыль на dashboard — только `ROLE_MANAGER` | `DashboardManagementTest::testSalesDoesNotSeeProfit` |
| S2 | High | `security.yaml` | новый раздел аналитики без правила доступа | `^/management` → `ROLE_MANAGER` + `#[IsGranted]` в контроллере | `AuthorizationMatrixTest` (management analytics), `DiscountSimulatorTest::testSalesHasNoAccess` |
| S3 | Medium | `OrderController::confirm` | продавец подтверждает чужой заказ (IDOR) | право `CONFIRM`: только свой заказ в статусе new | `SalesOrderVoterTest::testConfirmRules`, `FinalScenarioTest` |
| S4 | Medium | `OrderController::addItem` | добавить позицию в оплаченный заказ или снятый с продажи товар | проверки в `OrderService::addItem` | `OrderServiceTest::testAddItemOnlyToNewOrder`, `testInactiveProductCannotBeAdded` |
| S5 | Medium | новые формы заказа | CSRF на изменяющих POST | токены `order-confirm-*`, `order-add-item-*`, `order-recalculate-*` | `FinalScenarioTest` (успешные запросы с токеном) |
| S6 | Low | `ManagementController` | огромные числа → переполнение/тяжёлый расчёт | пределы: объём ≤ 1 000 000, цена ≤ 10 млн ₽, скидка 0–99 | `DiscountSimulatorTest::testInvalidInputGives422` |
| S7 | Low | API | изменяющие запросы, кроме `POST /api/customers`, без CSRF-токена | **принят риск**: только `application/json`, `SameSite=Lax`, нет CORS | — (README, «Известные ограничения») |
| S8 | Medium | вход | перебор паролей | **не исправлено**: нужен `symfony/rate-limiter` | — |

Проверено без замечаний: SQL — только параметры QueryBuilder/DQL, сортировка по белым спискам; XSS — автоэкранирование
Twig, `textContent` в JS; mass assignment — DTO и формы без лишних полей; загрузка — ЛР 9; ошибки — ЛР 11.

## 7. DevOps Engineer

> Ты - DevOps engineer. Проверь готовность проекта к production. Используй существующий deployment checklist.
> Проверь: Composer; APP_ENV; APP_DEBUG; cache; migrations; tests; secrets; public directory; logs; health endpoint.
> Не считай проект готовым, если хотя бы одна blocking check не проходит.

| Проверка (чек-лист) | Статус |
|---|---|
| Composer: `--no-dev --optimize-autoloader`, `composer validate` | в `deploy.sh` и `composer check` |
| `composer audit` | **проверить**: результат зависит от версий пакетов на момент установки |
| APP_ENV=prod, APP_DEBUG=0 | проверяется `pre-deploy-check.sh` |
| cache clear / warmup | в `deploy.sh` |
| migrations | в `deploy.sh`, после бэкапа; новые миграции ЛР 12 только добавляют колонку/таблицу — совместимы с откатом кода |
| tests | шлюз в `deploy.sh`; **проверить**: `composer check` → код 0 |
| secrets | корневой и `bizflow/.gitignore`; шаблон `deploy/env.prod.example` |
| public directory | `root …/bizflow/public` |
| logs | prod: JSON, ротация, `security.log` |
| health | `/health` с проверкой БД |

Вывод агента: **проект не считается готовым, пока не выполнены `composer check` (код 0) и `composer audit` без
уязвимостей** — это блокирующие проверки, их нельзя выполнить без установленного проекта.

## 8. Code Reviewer

> Ты - независимый senior reviewer. Считай, что этот проект завтра передается другой команде. Проверь: структуру;
> названия; типизацию; SOLID; контроллеры; сервисы; репозитории; entities; DTO; security; tests; dead code;
> дублирование; README; deployment. Не исправляй автоматически. Составь финальный список: BLOCKER, MAJOR, MINOR.
> После исправления BLOCKER и MAJOR выполни повторное ревью.

### Первое ревью

| Уровень | Замечание | Решение |
|---|---|---|
| BLOCKER | прибыль считалась бы по текущей себестоимости (см. Product Analyst) | исправлено: `unitCostCents` в позиции |
| BLOCKER | подзапрос DQL `SELECT 1` в фильтре клиентов не разбирается Doctrine | исправлено: `SELECT o1.id` |
| MAJOR | `SalesOrder::changeStatus()` публичный — можно обойти правила переходов | помечен `@internal`; все контроллеры и API вызывают только `OrderService::changeStatus()`; фикстуры задают статус через конструктор (история данных) |
| MAJOR | `MediaStorage` встраивался бы в контроллер, тесты не могли его получить | `public: true` в `services.yaml` с комментарием |
| MAJOR | в тестах `POST /api/customers` после ЛР 10 нужен токен — без него весь набор API красный | `ApiTestTrait::csrf()` |
| MINOR | `OrderController` вырос до 10 действий | оставлено: каждое действие — 5–10 строк, логика в `OrderService`; кандидат на разделение (`OrderItemController`) |
| MINOR | формат процентов и денег повторяется в шаблонах | оставлено; можно вынести в Twig-фильтр `money` |
| MINOR | часть тестов опирается на конкретные данные фикстур (VIP — Анна, «постоянный клиент» — Иван) | задокументировано в тестах; seed фиксирован |
| MINOR | `Product::update()` с пятью аргументами | оставлено, используется в одном месте (`ProductData`) |

### Повторное ревью (после исправлений)

BLOCKER — нет. MAJOR — нет. Остаются MINOR из таблицы и принятые риски S7, S8 (README, «Известные ограничения»).

## 9. Обязательные автоматические проверки

<!-- Вставь сюда реальный вывод своих команд -->
```
composer validate
composer audit
php bin/console about
php bin/console lint:yaml config --parse-tags
php bin/console lint:twig templates
php bin/console doctrine:schema:validate
php bin/console debug:router
php bin/phpunit
composer check
```
