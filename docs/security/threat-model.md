# Threat model — Parsimony (ЛР 6)

Подход: **Asset → Threat → Attack scenario → Mitigation → Verification.**
Приложение: контур продаж многофункционального задачника Parsimony на Symfony 7.4, регистрация, вход/выход, сессии, клиенты, заказы, товары, роли
`ROLE_USER < ROLE_SALES < ROLE_MANAGER < ROLE_ADMIN`.

## Активы

| Актив | Где хранится | Ценность |
|---|---|---|
| Учётные записи и hash паролей | таблица `app_user` | доступ к системе |
| Сессия пользователя | cookie `PHPSESSID` + сессия на сервере | действует от имени пользователя |
| Клиенты (имя, email, телефон) | `customer` | персональные данные |
| Заказы подписок, скидки, цены тарифов | `sales_order`, `order_item`, `product` | деньги компании |
| Параметры БД и `APP_SECRET` | `.env.local` (не в Git) | полный доступ к данным |

## Угрозы

| # | Угроза | Актив | Сценарий атаки | Защитный механизм | Проверка (тест) |
|---|---|---|---|---|---|
| 1 | **SQL injection** | все данные БД | В поиск клиентов вводят `' OR 1=1 --` или `%`, чтобы получить чужие данные или изменить запрос | Только Doctrine QueryBuilder/DQL с параметрами (`setParameter`); поле сортировки — из whitelist; `%` и `_` в LIKE экранируются | `CustomerControllerTest::testSearchWithPercentIsLiteral`, `testSortNotInWhitelistRejected`; в ЛР 2 — `SqlInjectionTest` |
| 2 | **XSS** | сессии других пользователей | В имя клиента записывают `<script>alert(1)</script>`; скрипт выполняется у менеджера, открывшего карточку | Автоэкранирование Twig, `\|raw` не используется; `nl2br` экранирует до замены переводов строк | `CustomerFormTest::testScriptIsEscapedNotExecuted` |
| 3 | **CSRF** | заказы, пользователи | Чужой сайт отправляет форму `POST /admin/users/5/delete` от имени вошедшего администратора | CSRF-токены во всех формах Symfony и в формах удаления/смены статуса/скидки/выхода; без верного токена — 403/422 | `SecurityScenariosTest::testDeleteWithoutValidCsrfTokenIsRejected`, `CustomerFormTest::testInvalidCsrfToken` |
| 4 | **Broken access control** | заказы, товары, пользователи | Продавец вручную открывает `/products/1/edit` или отправляет `POST /orders/7/delete`; пользователь регистрируется с полем `roles[]=ROLE_ADMIN` | Три уровня: `access_control` по URL, `#[IsGranted]` в контроллерах, `SalesOrderVoter` для действий над конкретным заказом; форма регистрации не содержит `roles` и отклоняет лишние поля; админ не может снять с себя роль | `AuthorizationMatrixTest` (35 случаев), `SalesOrderVoterTest`, `AuthenticationTest::testRegistrationCannotSetRoles`, `SecurityScenariosTest::testAdminCannotRemoveOwnAdminRole` |
| 5 | **Session theft** | сессия | Кража cookie через XSS или перехват по HTTP; фиксация сессии (подсунуть жертве свой ID) | Cookie сессии `HttpOnly` и `SameSite=Lax` (настройки Symfony по умолчанию); при входе ID сессии меняется (`session_fixation_strategy: migrate`); выход — POST с CSRF; при смене пароля старые сессии становятся недействительными (в сессии хранится crc32c от hash). В production — только HTTPS и `cookie_secure: true` | `AuthenticationTest::testLogout` |
| 6 | **Credential leakage** | пароли, `.env.local` | Утечка дампа БД или сессий; пароль БД попадает в Git | Пароли хешируются (`auto`: bcrypt/argon2id), открытый пароль не сохраняется (`mapped: false`); в сессии нет ни пароля, ни hash; `.env.local` в `.gitignore`; одинаковое сообщение при неверном email и неверном пароле | `AuthenticationTest::testRegistrationStoresHashAndGivesOnlyRoleUser`, `testSessionDoesNotContainPassword`, `UserAndDiscountTest::testSerializedUserDoesNotContainPasswordHash` |
| 7 | **Unsafe file access** | файлы сервера | Запрос вида `/../.env` или загрузка файла с путём `../../config` | Корень веб-сервера — только `public/`; приложение не открывает файлы по пути из запроса; загрузки файлов пока нет (появятся в ЛР с Flysystem — там имена генерируются сервером) | Ручная проверка: `curl -i "http://127.0.0.1:8000/../.env"` → 404 |
| 8 | **Information disclosure** | структура приложения, данные | Ошибка показывает stack trace, SQL или пароль БД; страница профиля другого пользователя по id | В `prod` — `APP_DEBUG=0`, пользователю только код ошибки; `/profile` без id — только свой профиль; `/request-info` не возвращает Cookie/Authorization | `PageTest::testRequestInfoHasNoSensitiveHeaders`, `AuthenticationTest::testProfileForRoleUser` |
| 9 | **Подбор пароля (brute force)** | учётные записи | Перебор паролей к `admin@…` | Сообщение об ошибке не раскрывает, существует ли email. **Не реализовано:** `login_throttling` (нужен `symfony/rate-limiter`) — рекомендуется включить в production | — (открытый риск) |
| 10 | **Заблокированный сотрудник** | заказы | Уволенный сотрудник входит со старым паролем | `UserChecker` не пускает `active = false`; voter отказывает отключённому пользователю | `AuthenticationTest::testBlockedUserCannotLogIn`, `SalesOrderVoterTest::testBlockedUserIsDenied` |

## Broken access control — матрица прав

| | dashboard | customers | create order | edit product | change status | delete order | user management |
|---|---|---|---|---|---|---|---|
| guest | 302 → /login | 302 | 302 | 302 | 302 | 302 | 302 |
| ROLE_USER | 403 | 403 | 403 | 403 | 403 | 403 | 403 |
| ROLE_SALES | 200 | 200 | 200 | 403 | 403 | 403 | 403 |
| ROLE_MANAGER | 200 | 200 | 200 | 200 | 302 (выполнено) | 302 (new/cancelled) | 403 |
| ROLE_ADMIN | 200 | 200 | 200 | 200 | 302 | 302 | 200 |

401 приложение не возвращает: у HTML-интерфейса с `form_login` неаутентифицированный пользователь
перенаправляется на страницу входа (302). Код 401 появится у API (ЛР с FOSRestBundle).
