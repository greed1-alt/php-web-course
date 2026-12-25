# AI log — Лабораторная работа 11

**Инструмент:** Claude (Anthropic)
**Тема:** «Многофункциональный задачник Parsimony» — контур продаж: клиенты-организации, тарифы и услуги задачника, заказы подписок.
**Цель:** подготовить приложение к production: Nginx + PHP-FPM, скрипты развёртывания и проверок,
`/health` с проверкой БД, production-логи, план отката и чек-лист.

## 1. Запрос DevOps-агенту

> Ты - DevOps engineer для Symfony. Проанализируй проект и подготовь production deployment checklist.
> Проверь: APP_ENV; APP_DEBUG; Composer; autoload; cache; Doctrine migrations; permissions; public directory; secrets;
> web server; logs; health checks; rollback. Не предполагай наличие Kubernetes или облачного сервиса.

### Ответ

Выбран вариант **Nginx + PHP-FPM** на одном Linux-сервере, без контейнеров и облака. Развёртывание — каталоги
`releases/<время>` и ссылка `current`: новая версия собирается рядом со старой, пользователи видят её только
после всех проверок, откат — смена ссылки.

| Тема | Состояние в проекте до ЛР 11 | Что сделано |
|---|---|---|
| APP_ENV / APP_DEBUG | `.env` из рецепта: `APP_ENV=dev`; ничего не мешало развернуть с debug | `deploy/env.prod.example`; `pre-deploy-check.sh` останавливает развёртывание без `APP_ENV=prod` или с `APP_DEBUG=1` |
| Composer | — | `composer install --no-dev --optimize-autoloader`, затем `composer dump-env prod` |
| cache | — | `cache:clear --no-warmup` + `cache:warmup` в prod, reload PHP-FPM для сброса OPcache |
| миграции | создаются `make:migration`, применяются вручную | в `deploy.sh` после резервной копии; стратегия expand → contract в `rollback.md` |
| permissions | — | код не доступен PHP-FPM на запись; запись только в `var/cache`, `var/log`, `var/storage` (чек-лист п. 18–20) |
| public directory | — | `root …/current/bizflow/public`; выполняется только `index.php` |
| secrets | `.env.local` вне Git благодаря `bizflow/.gitignore` из рецепта | корневой `.gitignore` с секретами, `shared/.env.local` с правами 600 |
| logs | только настройки рецепта | prod: JSON, ротация 14 дней, `fingers_crossed` по error, отдельный `security.log` |
| health | `/health` отдавал версии PHP и Symfony, БД не проверял | `SELECT 1`; 200/503; без версий, DSN и путей |
| rollback | — | `docs/deployment/rollback.md`; `deploy.sh` откатывает ссылку сам, если `/health` не ok |

Чек-лист — `docs/deployment/checklist.md` (30 пунктов, блокирующие отмечены «Б»).

## 2. Запрос security reviewer

> Ты - security reviewer. Проведи pre-production review Symfony-приложения. Ищи: debug в production; открытые .env;
> секреты в Git; directory listing; доступ к var/; доступ к vendor/; небезопасные permissions; небезопасные upload
> directories; необработанные stack traces; уязвимые Composer dependencies. Сформируй блокирующие deployment проблемы.

### Ответ

| # | Проблема | Серьёзность | Статус |
|---|---|---|---|
| 1 | Нет защиты от развёртывания с `APP_DEBUG=1` — в production открылись бы stack trace и Profiler | **блокирующая** | исправлено: проверка в `pre-deploy-check.sh` |
| 2 | Тесты не были условием развёртывания | **блокирующая** | исправлено: `deploy.sh` останавливается при любом FAIL проверок |
| 3 | Нет конфигурации веб-сервера: при корне на `bizflow/` открылись бы `.env`, `var/`, `vendor/` | **блокирующая** | исправлено: `root …/bizflow/public`, 404 для скрытых и служебных файлов, `autoindex off` |
| 4 | Уязвимые пакеты | **блокирующая, если `composer audit` что-то найдёт** | проверка в `pre-deploy-check.sh`; результат — в разделе 4 |
| 5 | `/health` и `/version` раскрывали версии PHP и Symfony | средняя | исправлено |
| 6 | Нет корневого `.gitignore`: секреты защищал только `bizflow/.gitignore` из рецепта | средняя | исправлено |
| 7 | Стандартная страница ошибки Symfony в prod без trace, но с английским текстом и без навигации | низкая | своя страница `error.html.twig` |
| 8 | Загрузки — `var/storage/media`, вне `public/`; отдаются через контроллер с проверкой прав и `nosniff` (ЛР 9) | — | проблемы нет |
| 9 | Права на файлы: если PHP-FPM может писать в код, уязвимость превращается в подмену кода | средняя | правило в чек-листе (п. 18–19) |
| 10 | Нет ограничения попыток входа (`login_throttling`) — осталось из ЛР 6 | средняя | **не исправлено**: нужен пакет `symfony/rate-limiter`; записано в известные ограничения |

Блокирующие проблемы 1–3 закрыты. Проблема 4 решается по факту `composer audit` перед каждым развёртыванием.

## 3. Тесты

- `tests/Controller/HealthTest.php` — `/health` отвечает `ok` с проверкой БД, доступен без входа, не содержит
  `mysql://`, `DATABASE_URL`, путей проекта, версии PHP.
- `tests/Unit/HealthControllerTest.php` — при ошибке БД ответ 503 и `fail`, текст исключения (логин, хост) наружу не попадает, ошибка уходит в лог.
- Логика `pre-deploy-check.sh` проверена ИИ на заглушках вместо `php`/`composer`: `APP_ENV=prod` + `APP_DEBUG=0` → код 0;
  `APP_DEBUG=1` → код 1; `APP_ENV=dev` → код 1; падение любой команды → код 1. На настоящем сервере скрипты не запускались.

## 4. Результаты проверки

<!-- Вставь сюда реальный вывод своих команд -->
```
composer validate
composer audit
php bin/console lint:yaml config --parse-tags
php bin/console lint:twig templates
php bin/console doctrine:schema:validate
php bin/phpunit
$env:APP_ENV='prod'; $env:APP_DEBUG='0'; php bin/console cache:clear
bash ../deploy/pre-deploy-check.sh . ../deploy/env.prod.example     (в Git Bash)
```
