/*
 * Что это: Скрипт страницы товара (ЛР 9).
 * Что делает: Показывает предпросмотр выбранной картинки и удаляет изображение запросом DELETE с CSRF-токеном
 *   без перезагрузки страницы.
 */

'use strict';

// ЛР 9: предпросмотр перед загрузкой и удаление изображения без перезагрузки страницы.
// Проверки здесь — только для удобства; сервер (Validator + ImageInspector) проверяет всё заново.

const MAX_BYTES = 5_000_000;
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

// --- Предпросмотр: id поля формы Symfony — media_upload_file ---
const input = document.querySelector('#media_upload_file');
const preview = document.querySelector('#preview');
const fileMessage = document.querySelector('#file-message');
let previewUrl = null;

function clearPreview() {
    if (preview === null) {
        return;
    }
    preview.hidden = true;
    preview.removeAttribute('src');
    if (previewUrl !== null) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
    }
}

if (input !== null && preview !== null && fileMessage !== null) {
    input.addEventListener('change', () => {
        clearPreview();
        const file = input.files[0];
        if (!file) {
            fileMessage.textContent = 'Файл не выбран.';
            return;
        }
        if (file.size === 0 || file.size > MAX_BYTES || !ALLOWED_TYPES.includes(file.type)) {
            fileMessage.textContent = 'Нужен JPEG, PNG или WebP размером до 5 MB.';
            return;
        }
        fileMessage.textContent = `${file.name}: ${file.size} байт; ${file.type}`;
        previewUrl = URL.createObjectURL(file);
        preview.src = previewUrl;
    });

    preview.addEventListener('load', () => {
        fileMessage.textContent += `; ${preview.naturalWidth} × ${preview.naturalHeight} px`;
        preview.hidden = false;
    });

    preview.addEventListener('error', () => {
        fileMessage.textContent = 'Браузер не смог прочитать изображение.';
        clearPreview();
    });
}

// --- Удаление: DELETE /media/{id} с CSRF-токеном в заголовке, ответ 204 ---
const mediaMessage = document.querySelector('#media-message');

for (const button of document.querySelectorAll('[data-delete-url]')) {
    button.addEventListener('click', async () => {
        if (!window.confirm('Удалить изображение?')) {
            return;
        }
        button.disabled = true;
        try {
            const response = await fetch(button.dataset.deleteUrl, {
                method: 'DELETE',
                headers: {'X-CSRF-Token': button.dataset.csrf},
            });
            if (response.status !== 204) {
                throw new Error(`HTTP ${response.status}`);
            }
            document.getElementById(button.dataset.target)?.remove();
            mediaMessage.textContent = 'Изображение удалено.';
        } catch (error) {
            mediaMessage.textContent = `Не удалось удалить: ${error instanceof Error ? error.message : 'ошибка запроса'}.`;
            button.disabled = false;
        }
    });
}
