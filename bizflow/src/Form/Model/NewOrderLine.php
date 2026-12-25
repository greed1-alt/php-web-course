<?php

/*
 * Что это: Строка формы нового заказа (ЛР 6).
 * Что делает: Товар и количество; пустая строка не учитывается.
 */

declare(strict_types=1);

namespace App\Form\Model;

use App\Entity\Product;
use Symfony\Component\Validator\Constraints as Assert;

/** Одна строка формы нового заказа. Пустая строка (без товара) игнорируется. */
final class NewOrderLine
{
    public ?Product $product = null;

    #[Assert\Range(notInRangeMessage: 'Количество от {{ min }} до {{ max }}.', min: 1, max: 100)]
    public ?int $quantity = 1;
}
