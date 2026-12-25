# Протокол воспроизводимости (установка на чистом окружении)

Цель – подтвердить, что другой человек разворачивает защищаемую версию только по README.
Выполняется в **отдельной** папке (или виртуальной машине), без копирования `vendor/`, `var/` и `.env.local`
из рабочей копии.

| Поле | Значение |
|---|---|
| Кто выполнял | `__________` |
| Дата | `__________` |
| Окружение | `__________` (ОС, PHP, MySQL, Composer) |
| Версия | `git clone https://github.com/greed1-alt/php-web-course && git checkout coursework-v1.0` → commit `______` |

| № | Шаг (команды из README) | Ожидается | Факт | Статус |
|---|---|---|---|---|
| 1 | `cd bizflow && composer install` (по `composer.lock`) | зависимости без ошибок, версии совпадают с lock | | |
| 2 | создать `.env.local` по `.env.example` (свой пароль БД) | файл не попадает в Git (`git status` чист) | | |
| 3 | `php bin/console doctrine:database:create` | база `bizflow_dev` создана | | |
| 4 | `php bin/console doctrine:migrations:migrate -n` | все миграции применены | | |
| 5 | `php bin/console doctrine:schema:validate` | Mapping OK, Database OK | | |
| 6 | `php bin/console doctrine:fixtures:load -n` | 20 клиентов, 30 товаров, 50 заказов, 5 пользователей | | |
| 7 | `php -S 127.0.0.1:8000 -t public` | главная открывается, вход `sales@parsimony.test` работает | | |
| 8 | `/api/doc` | Swagger UI со всеми 11 операциями | | |
| 9 | тестовая БД `--env=test` (create, migrate, fixtures) и `php bin/phpunit` | число тестов и итог записаны в `docs/testing/test-report.md` | | |
| 10 | `composer check` | код возврата 0 | | |
| 11 | `bash deploy/pre-deploy-check.sh` (Linux, при наличии) | код 0 при `APP_ENV=prod`, `APP_DEBUG=0` | | |

Отклонения от README и их исправления: `__________`.
