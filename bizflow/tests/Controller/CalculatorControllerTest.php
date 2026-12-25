<?php

/*
 * Что это: Функциональный тест калькулятора подписки.
 * Что делает: Пустая форма, расчёт, подсказка о выгодном тарифе и ошибка 422 при неверном вводе.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('pricing')]
#[Group('validation')]
final class CalculatorControllerTest extends WebTestCase
{
    public function testEmptyFormIsShown(): void
    {
        $client = static::createClient();
        $client->request('GET', '/calculator');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form#calculator-form');
        self::assertSelectorNotExists('#quote-result');
    }

    public function testQuoteIsCalculated(): void
    {
        $client = static::createClient();
        $client->request('GET', '/calculator?seats=10&months=12&plan=auto');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#quote-result', 'Business');
        self::assertSelectorTextContains('#quote-result', '10 000,00');
    }

    public function testCheaperPlanIsSuggested(): void
    {
        $client = static::createClient();
        $client->request('GET', '/calculator?seats=8&months=12&plan=team');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.suggestion', 'Business');
    }

    public function testInvalidInputReturns422(): void
    {
        $client = static::createClient();
        $client->request('GET', '/calculator?seats=abc&months=12');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'целые числа');
    }

    public function testSeatsOutsidePlanReturns422(): void
    {
        $client = static::createClient();
        $client->request('GET', '/calculator?seats=5&months=12&plan=enterprise');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'Enterprise');
    }
}
