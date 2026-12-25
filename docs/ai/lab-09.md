# AI log — Лабораторная работа 9

**Инструмент:** Claude (Anthropic)
**Тема:** «Многофункциональный задачник Parsimony» — контур продаж: клиенты-организации, тарифы и услуги задачника, заказы подписок.
**Цель:** часть 1 — основы JavaScript (события, файлы, DOM, JSON, fetch); часть 2 — безопасная загрузка изображений
товаров через Flysystem: сущность Media, проверка MIME и размеров, SHA-256, миниатюры, права, тесты.

# Часть 1. JavaScript-песочница

Файлы: `sandbox/js-basics/index.html`, `app.js`, `products.json`. Запуск: `php -S 127.0.0.1:8082 -t sandbox/js-basics`.

Проверка в консоли браузера (п. 0.4) на данных Parsimony: тариф Team, `priceCents: 450000`, `quantity = 2` →
`calculateTotal()` даёт `900000` (9 000 ₽).

## Три самостоятельных изменения

| Изменение | Где | В каком обработчике и почему |
|---|---|---|
| третий товар — «Модуль «Диаграмма Ганта»», 700 000 коп. | `products.json` | это данные, код менять не нужно: цикл `for...of` выводит все элементы `data` |
| своё сообщение об успехе: «Тарифов и модулей Parsimony в каталоге: 3» | `app.js`, обработчик `click` кнопки `#load` | сообщение ставится в `try` после цикла — только если запрос и разбор JSON прошли |
| размеры изображения «640 × 360 px» | `app.js`, обработчик `load` у `#preview` | `naturalWidth` и `naturalHeight` известны только после `load`: в `change` браузер ещё не прочитал картинку |

## Запрос ИИ

> Ты - преподаватель JavaScript и разработчик Symfony. Проверь мою учебную песочницу: переменные и функции;
> поиск элементов DOM; обработчики change, click, load и error; проверку размера файла; освобождение object URL;
> вывод пользовательских строк через textContent; fetch, response.ok, обработку JSON и ошибок.
> Не добавляй библиотеки и JavaScript-фреймворки. Не заменяй серверную проверку клиентской.
> Сначала перечисли ошибки, затем предложи минимальные исправления. После этого задай мне пять вопросов по моему коду.
> Не утверждай, что браузерный тест выполнен, если ты его не запускал.

### Ответ: ошибки и минимальные исправления

Ошибок, из-за которых песочница работает неправильно, нет. Замечания:

1. `file.type` может быть пустой строкой (Windows без ассоциации расширения) — тогда даже настоящая картинка получит
   «Браузер не определил допустимый тип». Исправлять не нужно: сервер всё равно проверит файл сам, а сообщение честное.
2. Если в `products.json` у товара нет `name`, на странице появится `undefined: … коп.` Минимальное исправление —
   пропускать такие элементы: `if (typeof product.name !== 'string') continue;`. В учебном файле все поля есть, оставлено как есть.
3. Цена выводится в копейках, как в задании. Для пользователя лучше рубли: `(product.priceCents / 100).toFixed(2)`.
4. `textContent` используется везде, `innerHTML` нет — имя файла вроде `<img src=x onerror=alert(1)>.png`
   выводится как текст. Это правильно.
5. `URL.revokeObjectURL()` вызывается при каждой смене файла, при ошибке и по кнопке «Очистить» — утечки object URL нет.

### Пять вопросов по коду (и мои ответы)

1. *Почему размеры картинки выводятся в `load`, а не в `change`?* — В `change` есть только сведения о файле;
   пиксели браузер декодирует позже, `naturalWidth` появляется после события `load`.
2. *Что будет, если два раза быстро нажать «Получить тарифы»?* — Ничего лишнего: кнопка становится `disabled`
   до `finally`, а `replaceChildren()` очищает список перед выводом.
3. *Почему `fetch` не бросает исключение при 404?* — `fetch` отклоняется только при сетевой ошибке; HTTP-ошибку
   нужно проверить через `response.ok`, поэтому там `throw new Error(...)`.
4. *Зачем `defer` у скрипта?* — Скрипт выполнится после разбора HTML, и `querySelector('#image')` найдёт элемент.
5. *Можно ли доверять `accept` и `file.type`?* — Нет: это подсказки браузера, их легко обойти. Поэтому в части 2
   сервер проверяет содержимое файла (`finfo`, `getimagesize`).

### Проверка в браузере

ИИ запускал страницу в headless Chrome (Playwright) — результат совпал с таблицей п. 0.9:

| Действие | Результат |
|---|---|
| «Получить тарифы Parsimony» | 3 пункта, «Тарифов и модулей Parsimony в каталоге: 3», в Network — GET `products.json` |
| повторное нажатие | снова 3 пункта, без дублей |
| PNG 640×360 | «board.png: 1485 байт; image/png; 640 × 360 px», предпросмотр виден |
| «Очистить» | «Файл не выбран.», предпросмотр скрыт |
| текстовый файл с именем `photo.jpg` | «Браузер не смог прочитать изображение.», предпросмотра нет |

<!-- Проверь сам: файл > 5 000 000 байт, пустой data, переименованный products.json — и запиши результат -->

# Часть 2. Загрузка изображений и Flysystem

## Запрос ИИ-агенту

> Ты - security-focused Symfony developer. Спроектируй безопасную загрузку изображений. Требования: Symfony UploadedFile;
> Validator; Flysystem; UUID/random storage key; проверка MIME; ограничение размера; проверка dimensions; SHA-256;
> thumbnail; Entity Media; удаление физического файла; authorization. Особо проверь: path traversal; double extension;
> поддельный Content-Type; исполнение загруженного PHP; перезапись существующего файла. Сначала предложи архитектуру.

### Ответ: архитектура

```
POST /products/{id}/media ─► MediaController (только HTTP)
        │  MediaUploadType: Assert\Image (5 MB, JPEG/PNG/WebP, ≤ 6000×6000, detectCorrupted)
        ▼
   MediaStorage ──► ImageInspector   MIME по содержимому (finfo) + getimagesize + SHA-256
        │       ──► ThumbnailGenerator   GD, ≤ 400×400, пропорции сохраняются
        │       ──► media.storage (Flysystem): local var/storage/media, в тестах — memory
        └──────► EntityManager: запись Media
GET /media/{id}[?variant=thumb] ─► MediaVoter VIEW ─► поток из хранилища, Content-Type из БД, nosniff
DELETE /media/{id} ─► MediaVoter DELETE ─► CSRF из заголовка X-CSRF-Token ─► запись, затем файлы
```

| Угроза | Защита |
|---|---|
| path traversal (`../../x.php`) | имя на диске — случайный ключ `a3/a3f1…e2.jpg`; имя пользователя только хранится для показа (`basename`, без управляющих символов) |
| double extension (`shell.php.jpg`, `shell.jpg.php`) | расширение на диске выбирается по настоящему MIME; `getClientOriginalName()` в путь не попадает |
| поддельный Content-Type от браузера | `getClientMimeType()` не используется; MIME определяет `finfo` по содержимому, и он должен совпасть с `getimagesize()` |
| исполнение загруженного PHP | хранилище в `var/storage/media`, вне `public/`; файл отдаётся только контроллером с `Content-Type` картинки и `X-Content-Type-Options: nosniff` |
| перезапись существующего файла | 128 случайных бит в ключе + проверка `fileExists()` перед записью + уникальный индекс `storage_key` |
| SVG с JavaScript | `image/svg+xml` не входит в разрешённые типы |
| «бомба» по размерам | `getimagesize()` читает только заголовок; больше 6000 px по стороне — отказ до создания миниатюры |
| файл без записи / запись без файла | файл не записался → `Media` не сохраняется; `flush()` упал → записанные файлы удаляются |
| удаление чужого файла | `MediaVoter`: менеджер удаляет только своё, администратор — любое; права проверяются раньше CSRF |

## Запрос ИИ-тестировщику

> Попытайся сломать механизм загрузки файлов. Создай тестовые случаи: ../file.jpg; ../../x.php; shell.php.jpg;
> shell.jpg.php; HTML вместо JPEG; SVG с JavaScript; слишком большое изображение; нулевой файл; повторное имя;
> неверный MIME; удаление чужого файла. Преврати сценарии в автоматизированные тесты там, где возможно.

### Ответ: сценарии → тесты

| Сценарий | Ожидание | Тест |
|---|---|---|
| `../file.jpg`, `../../x.jpg` (настоящий JPEG) | принят, на диске случайный ключ, в имени нет `/` | `MediaUploadTest::testDoubleExtensionAndPathTraversalNames`, `MediaStorageTest::testClientNameNeverBecomesPath` |
| `../../x.php` с PHP-кодом | 422 «Недопустимый тип файла (text/x-php)» | `testRejectedFile` («malware.php → photo.jpg»), `ImageInspectorTest` |
| `shell.php.jpg`, `shell.jpg.php` с содержимым JPEG | принят как `.jpg`, PHP не исполнится | `testDoubleExtensionAndPathTraversalNames` |
| HTML вместо JPEG | 422 | `testRejectedFile` |
| SVG с `<script>` | 422 | `testRejectedFile` |
| больше 5 MB | 422 | `testRejectedFile` |
| 6001 px по ширине | 422 | `testRejectedFile` |
| нулевой файл | 422 «Пустой файл.» | `testRejectedFile` |
| повторное имя / тот же файл дважды | два разных ключа, первый не перезаписан | `MediaStorageTest::testSameFileTwiceGetsDifferentKeys` |
| неверный MIME (GIF) | 422 | `testRejectedFile` |
| удаление чужого файла | 403, файл на месте | `testManagerCannotDeleteSomeoneElsesMedia`, `testSalesCannotDelete` |
| удаление без CSRF-токена | 403 | `testDeleteWithoutCsrfTokenRejected` |
| ошибка хранилища | `MediaStorageException`, `persist()` не вызывался | `MediaStorageTest::testStorageErrorDoesNotSaveMedia` |
| ошибка БД после записи файла | файлов в хранилище не осталось | `MediaStorageTest::testDatabaseErrorRemovesWrittenFiles` |

Что автоматизировать не получилось: исполнение PHP на настоящем веб-сервере (Apache/nginx) — в тестах его нет.
Это закрыто тем, что хранилище находится вне `public/`.

## Результаты проверки

Проверки из `ImageInspectorTest` и `ThumbnailGeneratorTest` (15 штук) ИИ прогнал на PHP 8.3 с GD упрощённым запускальщиком, без PHPUnit, — все прошли.
Остальные тесты требуют Symfony, Doctrine и Flysystem — их нужно запустить в проекте.

<!-- Вставь сюда реальный вывод своих команд -->
```
php bin/console lint:yaml config --parse-tags
php bin/phpunit tests/Unit/Media
php bin/phpunit tests/Media
php bin/phpunit
```
