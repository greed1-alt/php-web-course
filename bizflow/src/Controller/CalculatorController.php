<?php

/*
 * Что это: Калькулятор подписки Parsimony.
 * Что делает: Принимает число мест, срок и тариф из адреса и показывает расчёт через SubscriptionCalculator.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Service\SubscriptionCalculator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Калькулятор подписки Parsimony: /calculator?seats=10&months=12&plan=auto */
final class CalculatorController extends AbstractController
{
    #[Route('/calculator', name: 'calculator', methods: ['GET'])]
    public function index(Request $request, SubscriptionCalculator $calculator): Response
    {
        $input = [
            'seats' => $request->query->getString('seats', '10'),
            'months' => $request->query->getString('months', '12'),
            'plan' => $request->query->getString('plan', 'auto'),
        ];
        $quote = null;
        $error = null;

        // Пока форму не отправляли (нет ?seats=…), показываем только её
        if ($request->query->has('seats')) {
            $seats = filter_var($input['seats'], FILTER_VALIDATE_INT);
            $months = filter_var($input['months'], FILTER_VALIDATE_INT);

            if ($seats === false || $months === false) {
                $error = 'Количество мест и срок — целые числа.';
            } else {
                try {
                    $quote = $calculator->quote($seats, $months, $input['plan'] === 'auto' ? null : $input['plan']);
                } catch (\InvalidArgumentException $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $plans = [];
        foreach (SubscriptionCalculator::PLANS as $code => [$title, , , $yearCents]) {
            $plans[$code] = ['title' => $title, 'range' => $calculator->range($code), 'yearCents' => $yearCents];
        }

        return $this->render('calculator/index.html.twig', [
            'input' => $input,
            'plans' => $plans,
            'quote' => $quote,
            'error' => $error,
            'discountMonths' => SubscriptionCalculator::LONG_TERM_MONTHS,
            'discountPercent' => SubscriptionCalculator::LONG_TERM_DISCOUNT_PERCENT,
        ], new Response(null, $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
