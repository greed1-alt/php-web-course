# AI log — Лабораторная работа 6

**Инструмент:** Claude (Anthropic)
**Тема:** «Многофункциональный задачник Parsimony» — контур продаж: клиенты-организации, тарифы и услуги задачника, заказы подписок.
**Цель:** пользователи, регистрация, вход/выход, роли, access_control, voter, сессии, CSRF, threat model.

## 1. Запрос ИИ-агенту безопасности

> Ты - application security engineer. Проведи threat modeling Symfony-приложения Parsimony. Приложение содержит:
> регистрацию; login/logout; сессии; клиентов; заказы; товары; четыре роли. Используй подход:
> Asset -> Threat -> Attack scenario -> Mitigation -> Verification. Отдельно проверь broken access control.
> После threat model проанализируй security.yaml, контроллеры и voters текущего проекта.

### Ответ

Threat model — `docs/security/threat-model.md` (10 угроз, матрица прав).

Анализ проекта — что проверено и какие решения приняты:

| Где | Риск | Решение |
|---|---|---|
| `security.yaml` | защита только по URL: забытое правило открывает раздел | `access_control` + `#[IsGranted]` на контроллерах + voter для конкретного заказа |
| `security.yaml` | порядок правил: `^/products` (ROLE_SALES) перекрыл бы правило для редактирования | правило `^/products/(new\|\d+/edit)$` стоит выше общего |
| регистрация | mass assignment: `roles[]=ROLE_ADMIN` в запросе | в форме нет поля `roles`, лишние поля отклоняются; `setRoles([])` в контроллере |
| `User::setRoles` | произвольная строка роли | роли фильтруются по `ASSIGNABLE_ROLES` |
| админка | админ блокирует сам себя или снимает свою роль — система без администратора | запрет в `AdminUserController` |
| изменяющие операции | GET-ссылка «удалить» срабатывает с чужой страницы | только POST + CSRF-токен; права проверяются до токена (403) |
| `SalesOrderVoter` | права зависят только от роли | учитываются статус заказа, автор, активность пользователя |
| сессия | hash пароля в сериализованном токене | `User::__serialize()` сохраняет только crc32c от hash |
| вход | неактивный пользователь входит | `UserChecker` |
| вход | brute force | **открытый риск**: `login_throttling` не включён (нужен `symfony/rate-limiter`) |

## 2. Запрос ИИ-тестировщику

> Сгенерируй матрицу authorization tests. Строки: guest, ROLE_USER, ROLE_SALES, ROLE_MANAGER, ROLE_ADMIN.
> Столбцы: dashboard, customers, create order, edit product, change status, delete order, user management.
> После построения матрицы создай functional tests для каждого запрещенного и разрешенного класса операций.

### Ответ

| | dashboard | customers | create order | edit product | change status | delete order | user management |
|---|---|---|---|---|---|---|---|
| guest | 302 | 302 | 302 | 302 | 302 | 302 | 302 |
| ROLE_USER | 403 | 403 | 403 | 403 | 403 | 403 | 403 |
| ROLE_SALES | 200 | 200 | 200 | 403 | 403 | 403 | 403 |
| ROLE_MANAGER | 200 | 200 | 200 | 200 | 302 | 302 | 403 |
| ROLE_ADMIN | 200 | 200 | 200 | 200 | 302 | 302 | 200 |

- `tests/Controller/AuthorizationMatrixTest.php` — все 35 ячеек через DataProvider. Разрешённые POST-операции
  выполняются по-настоящему: CSRF-токен берётся из формы на странице заказа, ожидается редирект 302.
- `tests/Controller/SecurityScenariosTest.php` — сценарии из задания: guest → /dashboard, ROLE_USER → admin,
  ROLE_SALES → создание заказа и удаление пользователя, ROLE_MANAGER → редактирование товара, ROLE_ADMIN →
  управление пользователями; плюс CSRF, скидка, неактивный товар, дубликат артикула.
- `tests/Controller/AuthenticationTest.php` — регистрация, вход, выход, блокировка, сессия.
- `tests/Unit/Security/SalesOrderVoterTest.php` — решения voter без БД.

## 3. Результаты проверки

<!-- Вставь сюда реальный вывод своих команд -->
```
php bin/console debug:config security
php bin/phpunit
```

## 4. Доработка под тему Parsimony

- В форме товара (`ProductType`) — поля «Мест в тарифе» (`IntegerType`, необязательное) и «Оплата» (`EnumType`).
- Калькулятор `/calculator` доступен всем, включая гостей: правил `access_control` для него нет.
