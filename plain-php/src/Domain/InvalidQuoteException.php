<?php

/*
 * Что это: Исключение «неверные данные расчёта».
 * Что делает: Бросается калькулятором при отрицательном количестве, цене или скидке вне допустимых пределов.
 */

declare(strict_types=1);

namespace App\Domain;

/** Ошибка бизнес-правил (некорректные входные данные расчёта). */
final class InvalidQuoteException extends \InvalidArgumentException
{
}
