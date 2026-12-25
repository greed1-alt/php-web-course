<?php

/*
 * Что это: Управленческая аналитика (ЛР 12).
 * Что делает: Симулятор скидки для руководителя: проверяет ввод и показывает расчёт ProfitabilityService.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Service\ProfitabilityService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Управленческая аналитика (ЛР 12) — только для руководителя продаж и администратора. */
#[IsGranted('ROLE_MANAGER')]
final class ManagementController extends AbstractController
{
    public const int MAX_VOLUME = 1_000_000;
    public const int MAX_PRICE_CENTS = 1_000_000_000; // 10 млн ₽ за единицу

    /**
     * Симулятор скидки: что будет с выручкой и валовой прибылью, если дать скидку,
     * и на сколько должны вырасти продажи, чтобы прибыль не упала. Расчёты — в ProfitabilityService.
     */
    #[Route('/management/discount-simulator', name: 'management_discount_simulator', methods: ['GET'])]
    public function discountSimulator(Request $request, ProfitabilityService $profitability): Response
    {
        $input = [
            'volume' => $request->query->getString('volume', '100'),
            'price' => $request->query->getString('price', '4500'),
            'cost' => $request->query->getString('cost', '2800'),
            'discount' => $request->query->getString('discount', '10'),
        ];
        $errors = [];
        $simulation = null;

        if ($request->query->has('volume')) {
            $volume = filter_var($input['volume'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_VOLUME]]);
            $price = self::cents($input['price']);
            $cost = self::cents($input['cost']);
            $discount = filter_var($input['discount'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => ProfitabilityService::MAX_DISCOUNT_PERCENT]]);

            if ($volume === false) {
                $errors['volume'] = sprintf('Объём — целое число от 1 до %s.', number_format(self::MAX_VOLUME, 0, ',', ' '));
            }
            if ($price === null || $price <= 0 || $price > self::MAX_PRICE_CENTS) {
                $errors['price'] = 'Цена — положительное число рублей, не больше 10 млн (например, 4500 или 4500,50).';
            }
            if ($cost === null || $cost > self::MAX_PRICE_CENTS) {
                $errors['cost'] = 'Себестоимость — число рублей от 0 (например, 2800).';
            }
            if ($discount === false) {
                $errors['discount'] = sprintf('Скидка — целое число процентов от 0 до %d.', ProfitabilityService::MAX_DISCOUNT_PERCENT);
            }

            if ($errors === []) {
                $simulation = $profitability->simulate($volume, $price, $cost, $discount);
            }
        }

        return $this->render('management/discount_simulator.html.twig', [
            'input' => $input,
            'errors' => $errors,
            'simulation' => $simulation,
        ], new Response(null, $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /** «4500», «4500.5», «4 500,50» → копейки; null — не число. */
    private static function cents(string $rubles): ?int
    {
        $normalized = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($rubles));
        if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $normalized) !== 1) {
            return null;
        }
        [$int, $frac] = array_pad(explode('.', $normalized), 2, '0');

        return (int) $int * 100 + (int) str_pad($frac, 2, '0');
    }
}
