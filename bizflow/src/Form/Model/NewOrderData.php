<?php

/*
 * Что это: Данные формы «Новый заказ» (ЛР 6).
 * Что делает: Клиент и строки заказа; проверяет, что есть хотя бы один товар и товары не повторяются.
 */

declare(strict_types=1);

namespace App\Form\Model;

use App\Entity\Customer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Данные формы «Новый заказ» (DTO): в сущность попадают только после проверки. */
final class NewOrderData
{
    public const int LINES = 3;

    #[Assert\NotNull(message: 'Выберите клиента.')]
    public ?Customer $customer = null;

    /** @var list<NewOrderLine> */
    #[Assert\Valid]
    public array $lines = [];

    public static function withEmptyLines(): self
    {
        $data = new self();
        for ($i = 0; $i < self::LINES; ++$i) {
            $data->lines[] = new NewOrderLine();
        }

        return $data;
    }

    /** @return list<NewOrderLine> */
    public function filledLines(): array
    {
        return array_values(array_filter($this->lines, static fn (NewOrderLine $l) => $l->product !== null));
    }

    #[Assert\Callback]
    public function validateLines(ExecutionContextInterface $context): void
    {
        $lines = $this->filledLines();
        if ($lines === []) {
            $context->buildViolation('Добавьте в заказ хотя бы один товар.')->atPath('lines')->addViolation();

            return;
        }
        foreach ($lines as $line) {
            if ($line->quantity === null) {
                $context->buildViolation('Укажите количество для каждого выбранного товара.')->atPath('lines')->addViolation();

                return;
            }
        }
        $ids = array_map(static fn (NewOrderLine $l) => $l->product->getId(), $lines);
        if (count($ids) !== count(array_unique($ids))) {
            $context->buildViolation('Один товар выбран в нескольких строках.')->atPath('lines')->addViolation();
        }
    }
}
