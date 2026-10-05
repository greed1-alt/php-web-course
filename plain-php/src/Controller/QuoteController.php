<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\InvalidQuoteException;
use App\Domain\Money;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Service\QuoteCalculator;

/** Контроллер: разбирает запрос, вызывает сервис, формирует ответ. Бизнес-логики нет. */
final class QuoteController
{
    public function __construct(private readonly QuoteCalculator $calculator)
    {
    }

    public function __invoke(Request $request): Response
    {
        try {
            $quote = $this->calculator->calculate(
                $this->intParam($request, 'qty'),
                Money::fromString($request->get('price') ?? ''),
                $this->intParam($request, 'discount', '0'),
            );
        } catch (InvalidQuoteException $e) {
            return Response::html(
                View::page('400 Bad Request', '<p>' . View::e($e->getMessage()) . '</p>'),
                400,
            );
        }

        $rows = [
            'Количество' => $quote->quantity,
            'Цена' => $quote->price->format(),
            'Скидка, %' => $quote->discountPercent,
            'Сумма без скидки' => $quote->subtotal->format(),
            'Скидка' => $quote->discountAmount->format(),
            'Итого' => $quote->total->format(),
            'Рассчитано' => $quote->calculatedAt->format('Y-m-d H:i:s'),
        ];
        $html = '<table border="1" cellpadding="4">';
        foreach ($rows as $label => $value) {
            $html .= '<tr><th>' . View::e($label) . '</th><td>' . View::e($value) . '</td></tr>';
        }
        $html .= '</table>';

        return Response::html(View::page('Расчёт стоимости', $html));
    }

    private function intParam(Request $request, string $name, ?string $default = null): int
    {
        $value = $request->get($name) ?? $default;
        if ($value === null || filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new InvalidQuoteException(sprintf('Параметр "%s" должен быть целым числом.', $name));
        }

        return (int) $value;
    }
}
