# AI log — Лабораторная работа 8

**Инструмент:** Claude (Anthropic)
**Тема:** «Многофункциональный задачник Parsimony» — контур продаж: клиенты-организации, тарифы и услуги задачника, заказы подписок.
**Цель:** документированный REST API под `/api`: JSON, DTO, Validator, группы сериализации, единый формат ошибок,
FOSRestBundle, NelmioApiDocBundle (OpenAPI, Swagger UI), функциональные API-тесты.

## 1. Запрос ИИ API-архитектору

> Ты - REST API architect. Проанализируй Parsimony и спроектируй API для: customers; products; orders.
> Требования: RESTful URLs; корректные HTTP methods; корректные status codes; pagination; filtering; DTO; validation;
> serialization groups; единый error format; OpenAPI. Сначала создай контракт API в виде таблицы
> endpoint/method/request/response/status. Код пока не пиши.

### Ответ: контракт API

| Endpoint | Method | Request | Response | Status |
|---|---|---|---|---|
| `/api/customers` | GET | `?page&limit&search&sort` | `{data: Customer[], meta}` | 200, 400, 401, 403 |
| `/api/customers/{id}` | GET | — | `Customer` | 200, 401, 403, 404 |
| `/api/customers` | POST | `CreateCustomerRequest` | `Customer`, `Location` | 201, 400, 401, 403, 409, 415, 422 |
| `/api/customers/{id}` | PATCH | `UpdateCustomerRequest` (только меняемые поля) | `Customer` | 200, 400, 401, 403, 404, 409, 415, 422 |
| `/api/orders` | GET | `?page&limit&search&status&sort` | `{data: SalesOrder[], meta}` | 200, 400, 401, 403 |
| `/api/orders/{id}` | GET | — | `SalesOrder` с позициями | 200, 401, 403, 404 |
| `/api/orders` | POST | `CreateOrderRequest` | `SalesOrder` (id, number), `Location` | 201, 400, 401, 403, 415, 422 |
| `/api/orders/{id}/status` | PATCH | `ChangeOrderStatusRequest` | `SalesOrder` | 200, 400, 401, 403, 404, 409, 415, 422 |
| `/api/orders/{id}` | DELETE | — | пусто | 204, 401, 403, 404 |
| `/api/products` | GET | `?page&limit&search&status=active\|inactive&sort` | `{data: Product[], meta}` | 200, 400, 401, 403 |
| `/api/products/{id}` | GET | — | `Product` | 200, 401, 403, 404 |

Решения по контракту:

| Вопрос | Решение |
|---|---|
| ошибки | `{type, title, status, detail, errors[{field, message}]}`, `Content-Type: application/problem+json` |
| 400 или 422 | 400 — запрос нельзя разобрать (сломанный JSON, неизвестные поля, неверные `page`/`limit`/`sort`); 422 — JSON разобран, но данные неверные |
| 409 | email уже занят; переход статуса запрещён правилами `OrderStatus` |
| `limit` | 1–100, по умолчанию 20; `limit=100000` → 400 |
| что скрыто | `User` и пароли в API не попадают; у товара нет `costCents` и `marginCents`; у заказа нет `createdBy` и `manualDiscountPercent`; у клиента в заказе только `id`, `name`, `company` |
| аутентификация | та же сессия, что у сайта (вход на `/login`); гость получает 401 JSON, а не редирект |
| CSRF | изменяющие запросы принимаются только с `Content-Type: application/json` — обычная HTML-форма с чужого сайта такой запрос отправить не может |
| статус заказа | отдельный ресурс-действие `PATCH /orders/{id}/status`, а не PATCH всего заказа: так видно, что это переход по правилам |
| 204 | `DELETE /api/orders/{id}` — тела ответа нет |

## 2. Запрос ИИ adversarial tester

> Ты - adversarial API tester. Проанализируй /api. Создай негативные тесты: пустой JSON; сломанный JSON; лишние поля;
> wrong content-type; несуществующие ID; duplicate values; очень большие limit; отрицательная page; некорректный enum;
> неразрешенные операции; нарушение последовательности статусов. После этого запусти тесты и составь список найденных ошибок.

### Ответ: сценарии → тесты

| Сценарий | Ожидание | Тест |
|---|---|---|
| пустой JSON `{}` | 422, ошибки `name`, `email` | `CustomerApiTest::testEmptyJsonObject` |
| сломанный JSON | 400 | `testBrokenJson` |
| массив вместо объекта | 400 | `testJsonArrayInsteadOfObject` |
| лишние поля `id`, `createdAt` | 400, оба поля в `errors` | `testExtraFieldsRejected` |
| лишнее поле в позиции заказа (`unitPriceCents`) | 422 | `OrderApiTest::testLineWithExtraFieldRejected` |
| `Content-Type: application/x-www-form-urlencoded` | 415 | `testWrongContentType` |
| несуществующий id | 404 | `testMissingCustomerReturns404`, `testMissingOrderReturns404`, `testMissingProductReturns404` |
| неверный тип (`"name": 123`) | 422 | `testWrongTypeOfValue` |
| duplicate email (POST и PATCH) | 409 | `testDuplicateEmailReturns409`, `testPatchDuplicateEmailReturns409` |
| `limit=100000`, `limit=0` | 400 | `testBadQueryParameters` |
| `page=-1`, `page=abc` | 400 | `testBadQueryParameters` |
| `sort=password` | 400 | `testBadQueryParameters` |
| `?status=deleted`, `{"status": "deleted"}` | 400 / 422 | `testUnknownStatusInQuery`, `testUnknownStatusValueReturns422` |
| ROLE_SALES меняет статус | 403 | `testSalesCannotChangeStatus` |
| ROLE_USER читает заказы, гость — клиентов | 403 / 401 | `AccessAndProductApiTest` |
| `new → completed` | 409, статус не изменился | `testForbiddenTransitionReturns409` |
| товар снят с продажи, клиента нет | 422 | `testCreateWithInactiveProduct`, `testCreateWithUnknownCustomer` |
| PUT вместо PATCH | 405 JSON | `testMethodNotAllowed` |

### Что Symfony делает по умолчанию не так, как требует задание, и как исправлено

| Ошибка | Исправление |
|---|---|
| гость на `/api/...` получал 302 на HTML-страницу `/login` | `App\Security\ApiAwareEntryPoint`: для `/api` — JSON 401 |
| ошибки отдавались HTML-страницей Symfony (в dev — со stack trace) | `App\Api\ApiExceptionSubscriber`: всё в формате ApiError, для 5xx текст исключения скрыт |
| неизвестные поля молча игнорировались сериализатором | `ApiRequestDecoder` сравнивает ключи JSON со свойствами DTO → 400 |
| `"name": 123` превращалось в ошибку 500 | ошибки типов собираются (`COLLECT_DENORMALIZATION_ERRORS`) → 422 |
| в JSON кириллица была `К…` | `json_encode_options: JSON_UNESCAPED_UNICODE` |
| у товара в заказе подгружался каждый товар отдельным запросом | в `SalesOrderRepository::apiPage` добавлен JOIN товаров |
| стандартные «Access Denied.» и «No route found…» на английском | понятные тексты для 401/403/404/405 |

Известная особенность: для выполненного или отменённого заказа `PATCH /status` даёт **403**, а не 409 —
`SalesOrderVoter` запрещает менять статус заказа в конечном статусе ещё до проверки перехода.

<!-- После запуска php bin/phpunit допиши сюда, какие тесты упали в первый раз и что исправлено -->

## 3. Результаты проверки

<!-- Вставь сюда реальный вывод своих команд -->
```
php bin/console debug:router | Select-String api
php bin/console debug:config fos_rest
php bin/console debug:config nelmio_api_doc
php bin/phpunit tests/Api
php bin/phpunit
```

---

# Вставка ЛР 10. Вводный практикум по AJAX

По заданию ЛР 10 журнал AJAX-практикума ведётся здесь, в `lab-08.md`: страница работает с API из ЛР 8.

Файлы: `bizflow/src/Controller/FrontendSandboxController.php`, `bizflow/templates/sandbox/ajax.html.twig`,
`bizflow/public/js/frontend-basics.js`; изменён `CustomerApiController::create()` (CSRF), тесты
`tests/Api/CustomerApiTest.php`, `tests/Controller/FrontendSandboxTest.php`.

Проверка в консоли (п. 3.2): цикл по массиву `customers` выводит `1: Анна` и `2: Иван`;
`document.querySelector('h1').textContent = 'Учебная страница AJAX'` меняет заголовок до перезагрузки.

## Запрос ИИ

> Ты - разработчик JavaScript и Symfony. Проверь мою страницу AJAX и существующие API-методы. Проверь:
> GET-параметры и JSON-тело POST; обработку HTTP-ошибок и сетевых ошибок; пустой список; вывод пользовательских
> данных через textContent; серверную валидацию; сессионную аутентификацию; проверку CSRF-токена;
> сохранение действующих правил авторизации. Не отключай защиту ради успешного запроса. Не добавляй jQuery, React,
> Vue и другие фреймворки. Не создавай дубли существующих API-маршрутов. Сначала покажи найденные проблемы,
> затем предложи минимальный патч. Не утверждай, что тест пройден, если он не был запущен.

### Ответ: найденные проблемы

| # | Проблема | Минимальный патч |
|---|---|---|
| 1 | `POST /api/customers` работает по сессионной cookie, а CSRF-токен не проверял: защитой было только требование `Content-Type: application/json` | в начале `create()` — `isCsrfTokenValid('ajax_customer_create', X-CSRF-Token)`, иначе 403 в общем формате ошибок; токен сессионный (id не входит в `stateless_token_ids`) |
| 2 | после патча 1 все тесты `POST /api/customers` получили бы 403 | `ApiTestTrait::csrf()` берёт токен со страницы `/sandbox/ajax` в той же сессии; добавлены тесты без токена и с поддельным токеном |
| 3 | при остановленном сервере на странице появлялось браузерное «Failed to fetch» | `errorText()`: `TypeError` из `fetch` → «Нет связи с сервером…» |
| 4 | при 409/422 показывался только `detail`, без ошибок по полям | к сообщению добавляется `errors[]` из ответа: «email: …» |
| 5 | в OpenAPI у `POST /api/customers` не было заголовка токена | `#[OA\Parameter(name: 'X-CSRF-Token', in: 'header', required: true)]` и описание ответа 403 |

Проверено и проблем нет: GET-параметры собираются `URLSearchParams` (кодирование кириллицы и пробелов);
тело POST — `JSON.stringify`; пустой список → «Клиенты не найдены.»; все строки от сервера выводятся через
`textContent`; серверная валидация DTO из ЛР 8 не изменилась; `GET` токен не требует; `#[IsGranted('ROLE_SALES')]`
у страницы и у API-контроллера сохранены; новых маршрутов `/api/customers` не создано.

### Проверка в браузере

ИИ проверил JavaScript страницы в headless Chrome на **заглушке API** (маленький PHP-сервер с теми же адресами
и форматом ответов, без Symfony и MySQL). Это проверка только клиентской части:

| Действие | Результат на заглушке |
|---|---|
| кнопки после загрузки | включены (обработчики установлены) |
| «Загрузить клиентов» | 2 клиента; имя `<b>Иван</b>` показано текстом, а не жирным |
| поиск без совпадений | «Клиенты не найдены.» |
| создать клиента с новым email | «Клиент создан (id 3)…», после повторной загрузки он в списке |
| тот же email ещё раз | «HTTP 409: Клиент с email … уже существует. (email: занят)», сообщение красное |
| подменить `data-csrf-token` | «HTTP 403: Недействительный CSRF-токен.» |
| остановить сервер и нажать «Загрузить» | сообщение об отсутствии связи, кнопка снова активна |

<!-- Повтори таблицу п. 3.9 на настоящем приложении (Network → Fetch/XHR) и запиши результаты.
     Для запроса создания посмотри Request Method, Request Headers (X-CSRF-Token), Request Payload, статус и тело ответа. -->
