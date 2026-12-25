<?php

/*
 * Что это: Контроллер расчёта стоимости подписки.
 * Что делает: Разбирает параметры запроса /quote, вызывает QuoteCalculator и возвращает результат или ошибку
 *   400.
 */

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
        // Введённые значения возвращаются в форму (экранируются внутри View::quoteForm)
        $form = View::quoteForm($request->get('qty') ?? '', $request->get('price') ?? '', $request->get('discount') ?? '0');

        try {
            $quote = $this->calculator->calculate(
                $this->intParam($request, 'qty'),
                Money::fromString($request->get('price') ?? ''),
                $this->intParam($request, 'discount', '0'),
            );
        } catch (InvalidQuoteException $e) {
            return Response::html(
                View::page('400 Bad Request', '<p class="message message--error">' . View::e($e->getMessage()) . '</p>' . $form),
                400,
            );
        }

        $rows = [
            'Мест (лицензий)' => $quote->quantity,
            'Цена за место, руб.' => $quote->price->format(),
            'Скидка, %' => $quote->discountPercent,
            'Сумма без скидки' => $quote->subtotal->format(),
            'Скидка' => $quote->discountAmount->format(),
            'Итого' => $quote->total->format(),
            'Рассчитано' => $quote->calculatedAt->format('Y-m-d H:i:s'),
        ];
        $html = '<div class="table-scroll"><table><caption>Результат QuoteCalculator</caption><tbody>';
        foreach ($rows as $label => $value) {
            $html .= '<tr><th scope="row">' . View::e($label) . '</th><td>' . View::e($value) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';

        return Response::html(View::page('Расчёт стоимости подписки', $form . $html));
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
