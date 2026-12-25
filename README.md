# php-web-course – Parsimony

Репозиторий лабораторных работ по курсу PHP-веб-разработки (ЛР 1–12). Тема всех работ – «Многофункциональный задачник Parsimony».

## Назначение

**Parsimony** – многофункциональный задачник для команд (проекты, задачи, сроки, исполнители), который компания
продает организациям по подписке. Этот репозиторий – **контур продаж Parsimony**: учебный сквозной проект курса
PHP-веб-разработки (12 лабораторных, в заданиях он называется BizFlow).

| Модуль | Что умеет |
|---|---|
| Аутентификация и пользователи | вход по email, регистрация, 4 роли, блокировка, управление пользователями (админ) |
| Клиенты | организации-клиенты: просмотр, создание, изменение, поиск, фильтр (с заказами / без / новые), история заказов |
| Товары | тарифы, модули и услуги: себестоимость, цена, места и период оплаты, вкл./выкл. продажи, изображения |
| Заказы | оформление, добавление позиций, автоматические скидки и пересчет, номер `PRS-…`, статусы с правилами переходов, история |
| Экономика | выручка, себестоимость, валовая прибыль и маржа по заказу и за период, симулятор скидки |
| Dashboard | выручка, прибыль, маржа, заказы, средний заказ, клиенты, новые клиенты, топ-5, заказы по статусам; 7/30/90 дней или свой период |
| REST API и OpenAPI | `/api/customers`, `/api/orders`, `/api/products`, Swagger UI на `/api/doc` |
| Медиафайлы | загрузка изображений товаров через Flysystem, миниатюры 400×400, проверка содержимого |

Технические имена, заданные форматом сдачи, сохранены: каталог `bizflow/`, базы `bizflow_*`.

## Курсовая работа

Репозиторий – электронное приложение к курсовой работе «Проектирование и разработка корпоративной информационной
системы управления продажами подписок многофункционального задачника „Parsimony“ с панелью аналитики для
руководителя» (дисциплины КИС и «Разработка веб-приложений (PHP)»). Защищаемая версия – тег `coursework-v1.0`.

| Документ | Файл |
|---|---|
| Пояснительная записка | `docs/report/coursework.docx`, `docs/report/coursework.pdf` |
| Паспорт проекта | `docs/project-passport.md` |
| Требования (FR, NFR, BR, сценарии, матрица прав) | `docs/requirements.md` |
| Трассируемость | `docs/traceability.md` |
| Диаграммы (исходники и изображения) | `docs/architecture/` |
| Контракт API | `docs/api/README.md`, выгрузка `docs/api/openapi.yaml` |
| Протокол тестирования | `docs/testing/test-report.md` |
| Протокол чистой установки | `docs/deployment/clean-install-protocol.md` |
| Руководство пользователя | `docs/user-guide.md` |
| Использование ИИ | `docs/ai-usage.md`, `docs/ai/` |
| Опись электронного приложения | `docs/submission-manifest.md` |

### Фактически проверенные версии

Заполняется по своему окружению перед тегом `coursework-v1.0` (версии пакетов – в `bizflow/composer.lock`):

| Компонент | Версия |
|---|---|
| PHP (`php -v`) | 8.5.10 |
| Symfony (`php bin/console about`) | 7.4.27 |
| MySQL (`mysql --version`) | ______ |
| Composer (`composer -V`) | 2.__ |
| PHPUnit (`php bin/phpunit --version`) | 13.5.4 (по `bizflow/composer.lock`) |

## Быстрый запуск на localhost (одной командой)

В PowerShell из папки, где лежит `start-lab12.ps1`:

```
powershell -ExecutionPolicy Bypass -File .\start-lab12.ps1
```

Скрипт проверит PHP, Composer и MySQL, при первом запуске подготовит проект, спросит логин и пароль MySQL
(запишет их только в `.env.local`), создаст базу `bizflow_lab12`, миграции и демо-данные, затем запустит
`http://127.0.0.1:8000` и откроет браузер. Повторный запуск только стартует сервер; `-Reset` – заново база и данные.

## Системные требования

- PHP **8.4+** (проверено на 8.5) с расширениями `pdo_mysql`, `intl`, `mbstring`, `fileinfo`, `gd`, `ctype`, `iconv`
- Composer 2
- MySQL 8.0+ (или MariaDB 10.11+)
- для разработки – встроенный сервер `php -S`; для production – Nginx + PHP-FPM (`deploy/`)
- `php.ini`: `upload_max_filesize = 8M`, `post_max_size = 10M`

## Установка

```
git clone https://github.com/greed1-alt/php-web-course.git
cd php-web-course/bizflow
composer install
```

## Настройка БД

Создай `bizflow/.env.local` (в Git не попадает) и `bizflow/.env.test.local` с одинаковой строкой подключения:

```
DATABASE_URL="mysql://root:ВАШ_ПАРОЛЬ@127.0.0.1:3306/bizflow?serverVersion=8.0.36&charset=utf8mb4"
```

Для тестов Symfony сам добавит к имени базы суффикс `_test`.

## Миграции и тестовые данные

```
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:schema:validate
php bin/console doctrine:fixtures:load -n
```

То же для тестов – с `--env=test`. Если каталог `migrations/` пуст (в архивах лабораторных миграции не хранятся),
сначала `php bin/console make:migration`.

Фикстуры: 20 клиентов, 30 тарифов/модулей/услуг, 50 заказов (seed 2026 – данные одинаковы при каждой загрузке),
5 пользователей.

## Запуск

```
php -S 127.0.0.1:8000 -t public
```

Открыть `http://127.0.0.1:8000`. Песочницы: `php -S 127.0.0.1:8082 -t sandbox/js-basics` (JavaScript),
`php -S 127.0.0.1:8081 -t sandbox/frontend` (HTML/CSS), `plain-php/` – приложение без фреймворка (ЛР 1–2).

## Тесты

```
php bin/phpunit                       # все
php bin/phpunit --group api           # одна группа
composer check                        # полный контроль проекта, должен вернуть код 0
```

Группы: `pricing`, `profitability`, `discounts`, `order-transitions`, `validation`, `authentication`,
`authorization`, `crud`, `api`, `uploads`, а также `dashboard`, `deployment`, `final-scenario`.
Тестов: unit – больше 90, integration – 20, functional/API – больше 130 (с учетом DataProvider больше 300 проверок).

`composer check` (скрипт `bin/check.php`) запускает: `composer validate`, `composer audit`, `about`, `lint:yaml`,
`lint:twig`, `lint:container`, `doctrine:schema:validate`, `debug:router`, `phpunit` – и печатает сводку.

## Учетные записи (только test/dev, из фикстур)

Пароль у всех – `Parsimony-2026`.

| Email | Роль | Что доступно |
|---|---|---|
| `user@parsimony.test` | ROLE_USER | профиль |
| `sales@parsimony.test` | ROLE_SALES | клиенты, заказы (оформить, добавить позиции, подтвердить свой), dashboard без прибыли, API |
| `manager@parsimony.test` | ROLE_MANAGER | + статусы, ручная скидка, удаление заказов, товары и изображения, прибыль и маржа, симулятор скидки |
| `admin@parsimony.test` | ROLE_ADMIN | + управление пользователями |
| `blocked@parsimony.test` | заблокирован | вход запрещен |

## Структура проекта

```
php-web-course/
├── plain-php/             ЛР 1–2: PHP без фреймворка, PDO/MySQLi
├── sandbox/               песочницы: php-basics, frontend (HTML/CSS), js-basics
├── bizflow/               Symfony 7.4
│   ├── src/Controller/    тонкие контроллеры; Api/ — REST API
│   ├── src/Service/       бизнес-логика: OrderService, PricingService, ProfitabilityService, DashboardService…
│   ├── src/Service/Discount/   политики скидок
│   ├── src/Api/           DTO, разбор JSON, единый формат ошибок
│   ├── src/Media/         загрузка изображений (Flysystem)
│   ├── src/Entity/        User, Customer, Product, SalesOrder, OrderItem, OrderStatusChange, Media
│   ├── src/Security/      voter'ы, UserChecker, точка входа API
│   ├── templates/         Twig
│   ├── config/            services.yaml (явная настройка сервисов), packages/
│   ├── bin/check.php      composer check
│   └── tests/             Unit, Integration, Controller, Api, Media
├── deploy/                Nginx, PHP, deploy.sh, pre-deploy-check.sh
└── docs/                  ai/ (AI-логи ЛР 1–12, final-review.md), deployment/, security/
```

## API documentation

- Swagger UI: `http://127.0.0.1:8000/api/doc` (войти на сайте, запросы идут с той же сессией)
- OpenAPI JSON: `/api/doc.json`
- Ошибки: `{"type", "title", "status", "detail", "errors": [{"field", "message"}]}`, `application/problem+json`
- `POST /api/customers` требует заголовок `X-CSRF-Token` (токен со страницы `/sandbox/ajax`)

| Метод и адрес | Назначение |
|---|---|
| `GET /api/customers`, `GET /api/customers/{id}` | клиенты (`page`, `limit` ≤ 100, `search`, `sort`) |
| `POST /api/customers`, `PATCH /api/customers/{id}` | создать / изменить клиента |
| `GET /api/products`, `GET /api/products/{id}` | каталог (`status=active\|inactive`), без себестоимости |
| `GET /api/orders`, `GET /api/orders/{id}` | заказы (`status`, `search` по номеру и клиенту) |
| `POST /api/orders` | оформить заказ → 201, `id`, номер, `Location` |
| `PATCH /api/orders/{id}/status` | сменить статус по правилам (409 – запрещенный переход) |
| `DELETE /api/orders/{id}` | удалить новый или отмененный заказ → 204 |

## Deployment

Вариант – Nginx + PHP-FPM на Linux-сервере (`deploy/`):

- `deploy/nginx/parsimony.conf` – корень только `bizflow/public`, служебные файлы → 404;
- `deploy/deploy.sh` – релизы и ссылка `current`: версия из Git → `pre-deploy-check.sh` (тесты обязательны) →
  `composer install --no-dev --optimize-autoloader` → резервная копия БД → миграции → кэш → переключение → `/health`,
  при ошибке – автоматический откат;
- `GET /health` – приложение и БД, без секретов;
- `docs/deployment/checklist.md` (30 пунктов), `docs/deployment/rollback.md`.

Production-окружение: `APP_ENV=prod`, `APP_DEBUG=0`, свой `APP_SECRET` (шаблон – `deploy/env.prod.example`).

## Известные ограничения

- Нет ограничения попыток входа (`login_throttling` требует пакета `symfony/rate-limiter`).
- API работает на сессии сайта, токенов (JWT, OAuth) нет. CSRF-токен проверяется у `POST /api/customers`;
  остальные изменяющие запросы защищены требованием `Content-Type: application/json`, cookie `SameSite=Lax`
  и отсутствием CORS – чужой сайт такой запрос с cookie отправить не может.
- У заказов из фикстур нет истории статусов (она ведется для изменений после установки), а себестоимость в их
  позициях – та, что была у товара при загрузке фикстур.
- Цены в рублях, без НДС и валют. Скидки – целые проценты.
- Скрипты `deploy/` проверены синтаксически и на заглушках, но не на настоящем сервере.
- Скриншоты и миниатюры хранятся на локальном диске сервера; для нескольких серверов нужно общее хранилище
  (в Flysystem – смена адаптера в `config/packages/flysystem.yaml`).
