<?php

/*
 * Что это: Исключение «email уже занят» (ЛР 2).
 * Что делает: Сообщает контроллеру, что клиент с таким email уже есть, чтобы вернуть понятную ошибку.
 */

declare(strict_types=1);

namespace App\Domain;

final class DuplicateEmailException extends \RuntimeException
{
}
