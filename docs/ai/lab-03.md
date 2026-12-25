# AI log — Лабораторная работа 3

**Инструмент:** Claude (Anthropic)
**Тема:** «Многофункциональный задачник Parsimony» — контур продаж: клиенты-организации, тарифы и услуги задачника, заказы подписок.
**Цель:** песочница по основам PHP и базовое приложение Parsimony на Symfony 7.4: маршруты, контроллеры, HTTP.

## 0. Песочница PHP (часть 1)

`sandbox/php-basics/`:
- `01-procedural.php` — переменные, массивы, if, foreach, функция `findCustomerById(array, int): ?array`;
- `02-web.php` — GET-параметр и безопасный вывод через `htmlspecialchars`;
- `03-oop.php` — класс, конструктор с property promotion, `private/public/static`, интерфейс и реализация.

## 1. Запрос ИИ-агенту (senior Symfony developer)

> Ты - senior Symfony developer. Проанализируй текущий чистый Symfony-проект. Нужно реализовать:
> /, /health, /dashboard, /customers, /customers/{id}, /orders, /orders/{id}. Требования: контроллеры
> должны быть тонкими; маршруты - преимущественно PHP attributes; для id использовать route requirement;
> HTTP status codes должны быть корректными. Сначала составь план файлов. Затем реализуй по шагам.
> После каждой группы изменений запускай подходящую Symfony-команду проверки.

### План файлов (ответ ИИ)

| Группа | Файлы | Проверка |
|---|---|---|
| 1. Данные | `src/Model/Customer.php`, `Order.php`; `src/Service/CustomerCatalog.php`, `OrderCatalog.php`, `DashboardService.php` | `php bin/console debug:container App\Service` |
| 2. Контроллеры | `src/Controller/HomeController.php`, `HealthController.php`, `CustomerController.php`, `OrderController.php` | `php bin/console debug:router` |
| 3. Маршруты YAML/PHP | `config/routes/lab03.yaml` (`/about`), `config/routes/lab03.php` (`/version`) | `php bin/console lint:yaml config`, `debug:router` |
| 4. Шаблоны | `templates/base.html.twig`, `home/*`, `customer/*`, `order/*` | `php bin/console lint:twig templates` |
| 5. Тесты | `tests/Controller/*Test.php` | `php bin/phpunit` |

### Решения

- **Тонкие контроллеры:** контроллер только читает параметры запроса, вызывает сервис и возвращает Response.
  Данные и подсчёт показателей — в сервисах `App\Service`, которые Symfony внедряет через autowiring.
- **Данные пока в памяти** (`CustomerCatalog`, `OrderCatalog`): БД через Doctrine появится в следующих ЛР,
  контроллеры при этом не изменятся.
- **Requirement:** `requirements: ['id' => Requirement::POSITIVE_INT]` (`[1-9][0-9]*`).
  `/customers/0`, `/customers/-1`, `/customers/abc` не совпадают с маршрутом → 404.
- **Коды ответов:** 200 — успех; 404 — нет маршрута или запись не найдена (`createNotFoundException`);
  400 — некорректный параметр запроса (`/customers?limit=abc`, `/orders?status=deleted`, `BadRequestHttpException`).
- **/request-info:** только method, path, query, User-Agent. Cookie, Authorization и прочие заголовки не возвращаются.
- **Маршрут YAML** `/about` → `HomeController::about`; **маршрут PHP** `/version` → `HealthController::version`.
  Symfony автоматически загружает `config/routes/*.yaml` и `config/routes/*.php`.

## 2. Результаты проверки

<!-- Вставь сюда реальный вывод своих команд -->
```
php bin/console about
php bin/console debug:router        (полный вывод — docs/lab03-routes.txt)
php bin/console lint:yaml config --parse-tags
php bin/console lint:twig templates
php bin/phpunit
```

## 3. Проблемы при поднятии окружения

<!-- Заполни, если что-то пришлось чинить -->

## 4. Доработка под тему Parsimony

Запрос ИИ: «Добавь в проект то, что относится именно к задачнику Parsimony: логотип и небольшую функцию продаж».

- Логотип: SVG-знак `public/img/parsimony-mark.svg` в шапке `base.html.twig` и как иконка вкладки (`<link rel="icon">`).
- Калькулятор подписки `/calculator`: сервис `SubscriptionCalculator` (тарифы Team 1–9 мест, Business 10–49,
  Enterprise от 50; цена места в год как в каталоге; скидка 10 % за 24+ месяцев; подсказка «выгоднее тариф старше»),
  контроллер `CalculatorController`, шаблон `templates/calculator/index.html.twig`.
- Неверный ввод (`?seats=abc`, мест больше, чем допускает тариф) → 422 и сообщение на странице.
- Тесты: `tests/Unit/SubscriptionCalculatorTest.php`, `tests/Controller/CalculatorControllerTest.php`.
