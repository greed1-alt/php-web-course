# Контракт REST API подсистемы продаж

Спецификация OpenAPI 3 формируется из атрибутов контроллеров (NelmioApiDocBundle) и всегда соответствует
работающим маршрутам:

- Swagger UI – `GET /api/doc` (открыт без входа, «Try it out» работает в сессии вошедшего пользователя);
- JSON – `GET /api/doc.json`;
- выгрузка в файл для электронного приложения:
  `php bin/console nelmio:apidoc:dump --format=yaml > ../docs/api/openapi.yaml` (выполнить в `bizflow/`
  на защищаемой версии и закоммитить).

Аутентификация – сессия сайта (cookie после входа на `/login`). Гость получает `401`, роль без прав – `403`.
Тело запросов и ответов – `application/json`; ошибки – `application/problem+json`.

## Каталог операций

| № | Метод и URL | Назначение | Права | Успех | Ошибки |
|---|---|---|---|---|---|
| 1 | `GET /api/customers` | список клиентов; `page`, `limit` (1–100), `search`, `sort` | SALES | 200 `{data, meta}` | 400 неверный параметр |
| 2 | `GET /api/customers/{id}` | карточка клиента | SALES | 200 | 404 |
| 3 | `POST /api/customers` | создать клиента; заголовок `X-CSRF-Token` | SALES | 201 + `Location` | 400 неверный JSON или лишнее поле, 403 CSRF, 409 email занят, 415 не JSON, 422 поля |
| 4 | `PATCH /api/customers/{id}` | изменить переданные поля | SALES | 200 | 400 лишнее поле, 404, 409, 422 (имя и email нельзя обнулить) |
| 5 | `GET /api/products` | каталог; `status=active|inactive`, поиск, сортировка; без себестоимости | SALES | 200 `{data, meta}` | 400 |
| 6 | `GET /api/products/{id}` | карточка товара | SALES | 200 | 404 |
| 7 | `GET /api/orders` | заказы; фильтр `status`, поиск, сортировка | SALES | 200 `{data, meta}` | 400 неизвестный статус |
| 8 | `GET /api/orders/{id}` | заказ с позициями | SALES (VIEW) | 200 | 404 |
| 9 | `POST /api/orders` | оформить заказ `{customerId, lines:[{productId, quantity}]}` | SALES | 201 | 400, 415, 422 (неизвестный клиент, неактивный товар, нет строк, лишнее поле) |
| 10 | `PATCH /api/orders/{id}/status` | сменить статус `{status}` | CHANGE_STATUS (руководитель) | 200 | 403, 404, 409 запрещенный переход, 422 неизвестный статус |
| 11 | `DELETE /api/orders/{id}` | удалить новый или отмененный заказ | DELETE (руководитель) | 204 | 403, 404 |

## Формат ошибки

```json
{
  "type": "/api/problems/validation-error",
  "title": "Unprocessable Entity",
  "status": 422,
  "detail": "Данные не прошли проверку.",
  "errors": [{"field": "email", "message": "Некорректный email."}]
}
```

Stack trace, SQL и пути сервера в ответ не попадают (`ApiExceptionSubscriber`), подробности пишутся в журнал.
