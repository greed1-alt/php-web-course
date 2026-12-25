<?php

/*
 * Что это: Правило «VIP-клиент» (ЛР 7).
 * Что делает: Даёт скидку из настроек клиентам из списка business.vip_customers.
 */

declare(strict_types=1);

namespace App\Service\Discount;

use App\Entity\SalesOrder;

/**
 * VIP-клиенты — организации из списка business.vip_customers.
 * Список и процент передаются явно в config/services.yaml.
 */
final readonly class VipCustomerDiscountPolicy implements DiscountPolicyInterface
{
    /** @var list<string> */
    private array $vipEmails;

    /**
     * @param list<string> $vipEmails email контактных лиц VIP-клиентов
     */
    public function __construct(array $vipEmails, private int $percent)
    {
        if ($percent < 0 || $percent > 100) {
            throw new \InvalidArgumentException('Скидка VIP должна быть от 0 до 100 %.');
        }
        $this->vipEmails = array_map(mb_strtolower(...), $vipEmails);
    }

    public function supports(SalesOrder $order): bool
    {
        $email = $order->getCustomer()->getEmail();

        return $email !== null && in_array(mb_strtolower($email), $this->vipEmails, true);
    }

    public function discountPercent(SalesOrder $order): int
    {
        return $this->percent;
    }

    public function label(): string
    {
        return 'VIP-клиент';
    }
}
