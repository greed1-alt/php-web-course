<?php

declare(strict_types=1);

namespace App\Domain;

/** Ошибка бизнес-правил (некорректные входные данные расчёта). */
final class InvalidQuoteException extends \InvalidArgumentException
{
}
