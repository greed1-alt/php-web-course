# AI log — Лабораторная работа 4

**Инструмент:** Claude (Anthropic)
**Тема:** «Многофункциональный задачник Parsimony» — контур продаж: клиенты-организации, тарифы и услуги задачника, заказы подписок.
**Цель:** HTML, CSS, Twig, Symfony Forms, Validator, CSRF и flash-сообщения.

Проверка HTML-страницы (часть 1) — `docs/ai/lab-01.md`, раздел «Дополнение к ЛР 1».

## 1. Проверка CSS (часть 2)

> Ты - разработчик интерфейсов Symfony/Twig. Проверь HTML и CSS моего Parsimony: подключение файла стилей;
> селекторы и повторяющиеся правила; отступы и размеры; отображение формы на узком экране; прокрутку
> таблицы; видимость клавиатурного фокуса. Не устанавливай CSS-фреймворки. Не переписывай структуру
> приложения. Сначала объясни найденные проблемы, затем предложи минимальный патч.

### Найденные проблемы

1. В Symfony стили подключались бы дважды: через `public/css` и через AssetMapper (`assets/styles/app.css`
   из рецепта webapp). Стандартный `app.css` красит фон в голубой и перебивает наши стили.
2. Ошибки валидации Symfony Forms выводятся списком `<ul><li>`, для них не было стилей — они выглядели как
   обычный маркированный список.
3. Поле «Комментарий» в двухколоночной сетке занимало половину ширины.
4. Не было стилей для flash-сообщений и активного пункта меню.
5. Фокус клавиатуры виден (`:focus-visible`), `!important` не используется, повторов правил нет.

### Патч

- `public/css/frontend-basics.css` = стили песочницы + блок «Дополнения для Symfony-приложения»:
  `.field ul` (ошибки), `.field--wide` (поле на всю ширину), `.flash--success/error`, `aria-current` в меню.
- Стандартный `assets/styles/app.css` очищен, `{{ importmap('app') }}` в блоке `javascripts` сохранён.

Проверено при ширине 1280 / 768 / 360 px: меню переносится, форма становится одноколоночной,
таблица прокручивается внутри `.table-scroll`, рамка фокуса видна при переходе по Tab.

## 2. Запрос ИИ-агенту интерфейса

> Ты - Symfony/Twig developer. Нужно создать интерфейс управления клиентами. Используй: base.html.twig;
> template inheritance; partials; Symfony Form; Symfony Validator; flash messages. Не добавляй JavaScript
> framework. Не используй |raw для пользовательского контента. Сначала покажи структуру templates/.
> После подтверждения структуры реализуй шаблоны и формы.

### Структура templates/ (утверждена)

```
templates/
├── base.html.twig                 блоки title, stylesheets, javascripts, body
├── _partials/_menu.html.twig      меню: Главная, Клиенты, Заказы, Товары, Панель управления
├── _partials/_flash.html.twig     flash-сообщения
├── home/index.html.twig, about.html.twig
├── dashboard/index.html.twig
├── customer/index.html.twig       список + include _filters
├── customer/_filters.html.twig    поиск ?search= и сортировка ?sort=
├── customer/show.html.twig
├── customer/new.html.twig         include _form
├── customer/edit.html.twig        include _form
├── customer/_form.html.twig       общая форма
├── order/index.html.twig, show.html.twig
└── product/index.html.twig
```

### Реализация

- Модель `App\Model\Customer`: name, email, phone, company, comment; constraints атрибутами:
  `NotBlank`+`Length(2..100)` для name, `NotBlank`+`Email` для email, `Length(max 20)` для phone,
  `Length(max 150)` для company, `Length(max 1000)` для comment.
- `App\Form\CustomerType`: поля и подписи; CSRF `csrf_token_id: customer_form`.
- `GET|POST /customers/new`, `GET|POST /customers/{id}/edit`: `handleRequest` → `isSubmitted && isValid`
  → сохранение → `addFlash` → редирект (Post/Redirect/Get). При ошибках — та же форма со статусом 422.
- Поиск `?search=` по имени, email и компании; сортировка `?sort=` только из whitelist `id, name, email`,
  иначе 400.
- Twig-конструкции: `extends`, `block`, `include`, `for … else`, `if`. Фильтры: `length`, `lower`, `upper`,
  `default`, `date`, `number_format`, `capitalize`, `nl2br`. `|raw` не используется.
- Данные клиентов хранятся в JSON-файле `var/data/customers_<env>.json` до подключения Doctrine.

## 3. Запрос ИИ-тестировщику

> Проведи негативное тестирование формы CustomerType. Проверь: пустые строки; невалидный email; очень
> длинные значения; HTML; строку <script>alert(1)</script>; неверный CSRF token; неизвестные поля.
> Создай functional tests. Запусти их и исправь найденные проблемы.

### Тесты (`tests/Controller/CustomerFormTest.php`)

| Проверка | Ожидание |
|---|---|
| открытие формы | 200, есть `customer[_token]` |
| успешное создание | редирект на `/customers/6`, flash «создан» |
| пустое имя / только пробелы | 422, «Укажите имя клиента.» |
| невалидный email | 422, «Некорректный email.» |
| комментарий 1001 символ, имя 101, телефон 21 | 422, сообщения Length |
| неверный / отсутствующий CSRF token | 422, клиент не создан |
| неизвестное поле `isAdmin` | 422 («форма не должна содержать лишних полей») |
| `<script>alert(1)</script>`, `<b>`, `<img onerror>` | сохраняются как текст, на странице `&lt;script&gt;` |
| редактирование | редирект, flash, новое имя |

### Найденные и исправленные проблемы

1. **Поле name типа `string` (не nullable):** пустое поле формы давало `null` → `TypeError` и 500 вместо
   ошибки валидации. Исправлено: свойства модели `?string`, проверку выполняет `NotBlank`.
2. **Стандартный stateless CSRF рецепта Symfony 7.4** (`token_id: submit`) проверяет заголовки Origin/
   cookie, и тест с подменённым токеном вёл себя иначе, чем ожидалось. Исправлено: у формы свой
   `csrf_token_id`, токен хранится в сессии и сверяется сервером.
3. **Комментарий выводился одной строкой.** Добавлен `|nl2br`: он сначала экранирует текст, поэтому XSS
   не появляется (проверено тестом с `<img onerror>`).

## 4. Результаты проверки

<!-- Вставь сюда реальный вывод своих команд -->
```
php bin/console lint:twig templates
php bin/console lint:yaml config --parse-tags
php bin/console debug:validator 'App\Model\Customer'
php bin/phpunit
```

## 5. Доработка под тему Parsimony

- Логотип Parsimony в шапке и иконка вкладки: Symfony-шаблон, `plain-php` и `sandbox/frontend`; класс `.brand` в CSS.
- У товара появились условия тарифа: `seats` (мест в тарифе) и `BillingPeriod` (в месяц / в год / разово).
  На `/products` выводятся «Мест», «Оплата» и «Место в месяц» (например, Business на 10 мест — 83,33 ₽).
- Цены в `ProductCatalog` исправлены на копейки (было 10000 = 100 ₽ за Business, стало 1 000 000 = 10 000 ₽).
- Тест: `tests/Unit/ProductSeatPriceTest.php`; в меню добавлен пункт «Калькулятор».
