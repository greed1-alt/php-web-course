/*
 * Что это: Скрипт AJAX-страницы (ЛР 10).
 * Что делает: Загружает список клиентов из GET /api/customers и создаёт клиента через POST с CSRF-токеном,
 *   показывает ошибки API на странице.
 */

'use strict';

// ЛР 10: страница /sandbox/ajax получает и создаёт клиентов Parsimony через /api/customers без перезагрузки.

const searchForm = document.querySelector('#search-form');
const createForm = document.querySelector('#create-form');

const searchButton = searchForm.querySelector('button');
const createButton = createForm.querySelector('button');

const customerList = document.querySelector('#customer-list');
const listMessage = document.querySelector('#list-message');
const createMessage = document.querySelector('#create-message');

function showMessage(element, text, isError = false) {
    element.textContent = text;
    element.classList.toggle('message--error', isError);
}

// fetch() бросает TypeError, если сервер недоступен; остальные ошибки — наши Error с текстом.
function errorText(error) {
    if (error instanceof TypeError) {
        return 'Нет связи с сервером. Проверьте, что он запущен, и повторите.';
    }

    return error instanceof Error ? error.message : 'Ошибка сети.';
}

// Общая проверка ответа API.
async function readApiResponse(response) {
    if (response.redirected) {
        throw new Error('Сервер перенаправил запрос. Войдите и обновите страницу.');
    }

    if (response.status >= 500) {
        throw new Error(`Ошибка сервера: HTTP ${response.status}`);
    }

    if (response.status === 204) {
        return null;
    }

    const contentType = response.headers.get('Content-Type') ?? '';

    if (
        !contentType.includes('application/json') &&
        !contentType.includes('application/problem+json')
    ) {
        throw new Error(`Ожидался JSON. Получен ответ HTTP ${response.status}.`);
    }

    const data = await response.json();

    if (!response.ok) {
        const detail =
            data && typeof data.detail === 'string'
                ? data.detail
                : 'Запрос отклонен. Проверьте введенные данные.';

        // Ошибки по полям из единого формата API: [{field, message}]
        const fieldErrors = Array.isArray(data?.errors)
            ? data.errors.map((e) => `${e.field}: ${e.message}`).join('; ')
            : '';

        throw new Error(`HTTP ${response.status}: ${detail}${fieldErrors ? ` (${fieldErrors})` : ''}`);
    }

    return data;
}

// Получение списка клиентов.
searchForm.addEventListener('submit', async (event) => {
    event.preventDefault();

    if (searchButton.disabled) {
        return;
    }

    searchButton.disabled = true;
    customerList.replaceChildren();
    showMessage(listMessage, 'Загрузка...');

    try {
        const fields = new FormData(searchForm);

        const query = new URLSearchParams({
            search: String(fields.get('search') ?? '').trim(),
            page: '1',
            limit: '10'
        });

        const response = await fetch(`${searchForm.action}?${query}`, {
            headers: {
                Accept: 'application/json'
            },
            credentials: 'same-origin'
        });

        const data = await readApiResponse(response);

        if (!data || !Array.isArray(data.data)) {
            throw new Error('API вернул неверный формат списка.');
        }

        for (const customer of data.data) {
            const item = document.createElement('li');

            // Пользовательские данные вставляются как текст, а не HTML.
            item.textContent = `${customer.name} - ${customer.email}`
                + (customer.company ? ` (${customer.company})` : '');

            customerList.append(item);
        }

        showMessage(
            listMessage,
            data.data.length === 0
                ? 'Клиенты не найдены.'
                : `Показано клиентов: ${data.data.length} из ${data.meta?.total ?? data.data.length}.`
        );
    } catch (error) {
        showMessage(listMessage, errorText(error), true);
    } finally {
        searchButton.disabled = false;
    }
});

// Создание клиента.
createForm.addEventListener('submit', async (event) => {
    event.preventDefault();

    if (createButton.disabled || !createForm.reportValidity()) {
        return;
    }

    createButton.disabled = true;
    showMessage(createMessage, 'Сохранение...');

    try {
        const fields = new FormData(createForm);

        const payload = {
            name: String(fields.get('name') ?? '').trim(),
            email: String(fields.get('email') ?? '').trim()
        };

        // Компания необязательна: пустое поле не отправляем
        const company = String(fields.get('company') ?? '').trim();
        if (company !== '') {
            payload.company = company;
        }

        const response = await fetch(createForm.action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-Token': createForm.dataset.csrfToken
            },
            body: JSON.stringify(payload)
        });

        const created = await readApiResponse(response);

        createForm.reset();

        showMessage(
            createMessage,
            `Клиент создан (id ${created?.id ?? '?'}). Нажмите «Загрузить клиентов», чтобы обновить список.`
        );
    } catch (error) {
        // При сетевой ошибке запрос не повторяется автоматически: запись могла сохраниться
        showMessage(createMessage, errorText(error), true);
    } finally {
        createButton.disabled = false;
    }
});

// Обработчики установлены - интерфейс готов к работе.
searchButton.disabled = false;
createButton.disabled = false;
