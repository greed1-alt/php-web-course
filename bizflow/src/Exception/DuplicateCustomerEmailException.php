<?php

/*
 * Что это: Исключение «клиент с таким email уже есть» (ЛР 8).
 * Что делает: Сообщает API, что нужно ответить кодом 409.
 */

declare(strict_types=1);

namespace App\Exception;

final class DuplicateCustomerEmailException extends \DomainException
{
    public function __construct(public readonly string $email)
    {
        parent::__construct(sprintf('Клиент с email %s уже существует.', $email));
    }
}
