<?php

/*
 * Что это: Исключение «файл не прошёл проверку» (ЛР 9).
 * Что делает: Сообщает форме, какую ошибку показать у поля файла.
 */

declare(strict_types=1);

namespace App\Media;

/** Файл не прошёл серверную проверку: не то содержимое, размер или габариты. */
final class InvalidImageException extends \RuntimeException
{
}
