<?php

/*
 * Что это: Исключение «неверные данные заказа» (ЛР 2).
 * Что делает: Бросается, если в заказе нет позиций или в позиции неверные количество или цена.
 */

declare(strict_types=1);

namespace App\Domain;

final class InvalidOrderException extends \InvalidArgumentException
{
}
