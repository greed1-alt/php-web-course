<?php

/*
 * Что это: Тест симулятора скидки (ЛР 12).
 * Что делает: Расчёт сценариев и нужного объёма, невозможная компенсация, дробные цены, ошибки ввода и права
 *   доступа.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\LoginTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** /management/discount-simulator (ЛР 12): расчёт, ошибки ввода, доступ только руководителю. */
#[Group('profitability')]
#[Group('authorization')]
final class DiscountSimulatorTest extends WebTestCase
{
    use LoginTrait;

    public function testManagerComparesScenarios(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $client->request('GET', '/management/discount-simulator?volume=100&price=1000&cost=600&discount=10');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#simulation-result', '100 000,00 ₽'); // выручка без скидки
        self::assertSelectorTextContains('#simulation-result', '90 000,00 ₽');  // со скидкой
        self::assertSelectorTextContains('#simulation-result', '40,00 %');      // маржа без скидки
        self::assertSelectorTextContains('#simulation-result', '33,33 %');      // маржа со скидкой
        self::assertSelectorTextContains('#compensation', '134 шт.');
        self::assertSelectorTextContains('#compensation', '34,00 %');
    }

    public function testImpossibleCompensation(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $client->request('GET', '/management/discount-simulator?volume=100&price=1000&cost=950&discount=10');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#compensation', 'нельзя');
    }

    public function testDecimalPricesAccepted(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $client->request('GET', '/management/discount-simulator?volume=3&price=' . urlencode('4 500,50') . '&cost=2800.25&discount=5');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#simulation-result', '13 501,50 ₽');
    }

    public function testInvalidInputGives422(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'manager@parsimony.test');
        $client->request('GET', '/management/discount-simulator?volume=0&price=abc&cost=-1&discount=150');

        self::assertResponseStatusCodeSame(422);
        foreach (['volume', 'price', 'cost', 'discount'] as $field) {
            self::assertSelectorExists('#' . $field . '-error');
        }
        self::assertSelectorNotExists('#simulation-result');
    }

    public function testSalesHasNoAccess(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');
        $client->request('GET', '/management/discount-simulator');

        self::assertResponseStatusCodeSame(403);
    }

    public function testGuestIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/management/discount-simulator');

        self::assertResponseRedirects('/login');
    }
}
