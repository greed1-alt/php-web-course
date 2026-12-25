<?php

/*
 * Что это: Исключение «ошибка хранилища» (ЛР 9).
 * Что делает: Сообщает, что файл не удалось записать или прочитать.
 */

declare(strict_types=1);

namespace App\Media;

/** Хранилище не смогло записать или прочитать файл. */
final class MediaStorageException extends \RuntimeException
{
}
