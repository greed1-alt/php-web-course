<?php

/*
 * Что это: Калькулятор подписки Parsimony.
 * Что делает: Подбирает тариф по числу мест, считает стоимость за срок со скидкой и подсказывает более
 *   выгодный тариф.
 */

declare(strict_types=1);

namespace App\Service;

/**
 * Калькулятор подписки на задачник Parsimony.
 *
 * Цена задаётся за одно место в год (в копейках) и совпадает с каталогом:
 * Team — 4 500 ₽ за место (PT-002), Business — 10 000 ₽ за 10 мест (PB-001),
 * Enterprise — 32 000 ₽ за 50 мест (PE-003). Чем больше мест в тарифе, тем дешевле место.
 */
final class SubscriptionCalculator
{
    /** код => [название, минимум мест, максимум мест (null — без ограничения), цена места в год, коп.] */
    public const array PLANS = [
        'team' => ['Team', 1, 9, 450_000],
        'business' => ['Business', 10, 49, 100_000],
        'enterprise' => ['Enterprise', 50, null, 64_000],
    ];

    public const int MAX_SEATS = 1000;
    public const int MAX_MONTHS = 36;

    /** Оплата сразу за 24 месяца и больше — скидка 10 %. */
    public const int LONG_TERM_MONTHS = 24;
    public const int LONG_TERM_DISCOUNT_PERCENT = 10;

    /**
     * @param string|null $plan код тарифа; null — подобрать по числу мест
     *
     * @throws \InvalidArgumentException если места, срок или тариф заданы неверно
     */
    public function quote(int $seats, int $months, ?string $plan = null): SubscriptionQuote
    {
        if ($seats < 1 || $seats > self::MAX_SEATS) {
            throw new \InvalidArgumentException(sprintf('Количество мест — от 1 до %d.', self::MAX_SEATS));
        }
        if ($months < 1 || $months > self::MAX_MONTHS) {
            throw new \InvalidArgumentException(sprintf('Срок подписки — от 1 до %d месяцев.', self::MAX_MONTHS));
        }

        $plan ??= $this->planFor($seats);
        if (!isset(self::PLANS[$plan])) {
            throw new \InvalidArgumentException('Неизвестный тариф.');
        }
        if (!$this->fits($plan, $seats)) {
            throw new \InvalidArgumentException(sprintf('Тариф %s: %s мест, а указано %d.', self::PLANS[$plan][0], $this->range($plan), $seats));
        }

        $subtotal = $this->subtotal($plan, $seats, $months);
        $discount = $this->discount($subtotal, $months);

        return new SubscriptionQuote(
            plan: $plan,
            planTitle: self::PLANS[$plan][0],
            seats: $seats,
            months: $months,
            seatPerMonthCents: (int) round(self::PLANS[$plan][3] / 12),
            subtotalCents: $subtotal,
            discountCents: $discount,
            totalCents: $subtotal - $discount,
            suggestion: $this->cheaperPlan($plan, $seats, $months, $subtotal - $discount),
        );
    }

    /** Тариф по числу мест: Team до 9, Business 10–49, Enterprise от 50. */
    public function planFor(int $seats): string
    {
        foreach (array_keys(self::PLANS) as $code) {
            if ($this->fits($code, $seats)) {
                return $code;
            }
        }

        throw new \InvalidArgumentException('Для такого числа мест тарифа нет.');
    }

    /** Строка «1–9» или «от 50» для подсказок в форме. */
    public function range(string $plan): string
    {
        [, $min, $max] = self::PLANS[$plan];

        return $max === null ? 'от ' . $min : $min . '–' . $max;
    }

    private function fits(string $plan, int $seats): bool
    {
        [, $min, $max] = self::PLANS[$plan];

        return $seats >= $min && ($max === null || $seats <= $max);
    }

    /** Цена места в год × места × месяцы / 12, округление до копейки. */
    private function subtotal(string $plan, int $seats, int $months): int
    {
        return (int) round(self::PLANS[$plan][3] * $seats * $months / 12);
    }

    private function discount(int $subtotal, int $months): int
    {
        return $months >= self::LONG_TERM_MONTHS
            ? (int) round($subtotal * self::LONG_TERM_DISCOUNT_PERCENT / 100)
            : 0;
    }

    /**
     * Иногда выгоднее взять тариф старше и докупить места до его минимума:
     * 8 мест в Team на год — 36 000 ₽, а 10 мест в Business — 10 000 ₽.
     */
    private function cheaperPlan(string $current, int $seats, int $months, int $currentTotal): ?PlanSuggestion
    {
        $best = null;
        foreach (self::PLANS as $code => [$title, $min]) {
            if ($code === $current || $min <= $seats) {
                continue; // смотрим только тарифы, где мест нужно взять больше, чем просили
            }
            $subtotal = $this->subtotal($code, $min, $months);
            $total = $subtotal - $this->discount($subtotal, $months);
            if ($total < $currentTotal && ($best === null || $total < $best->totalCents)) {
                $best = new PlanSuggestion($code, $title, $min, $total, $currentTotal - $total);
            }
        }

        return $best;
    }
}
