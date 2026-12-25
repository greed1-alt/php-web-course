<?php

/*
 * Что это: Тест AJAX-страницы (ЛР 10).
 * Что делает: Страница доступна продавцу, содержит CSRF-токен и не кэшируется; ROLE_USER и гостю — отказ.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

/** Страница /sandbox/ajax (ЛР 10): доступ, CSRF-токен и запрет кэширования. */
#[Group('api')]
#[Group('authorization')]
final class FrontendSandboxTest extends WebTestCase
{
    use LoginTrait;

    public function testSalesOpensPageWithToken(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');
        $crawler = $client->request('GET', '/sandbox/ajax');

        self::assertResponseIsSuccessful();
        self::assertNotSame('', (string) $crawler->filter('#create-form')->attr('data-csrf-token'));
        self::assertSelectorExists('script[src="/js/frontend-basics.js"]');
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        // Кнопки включает JavaScript после установки обработчиков
        self::assertNotNull($crawler->filter('#create-form button')->attr('disabled'));
    }

    public function testRoleUserIsForbidden(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'user@parsimony.test');
        $client->request('GET', '/sandbox/ajax');

        self::assertResponseStatusCodeSame(403);
    }

    public function testGuestIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/sandbox/ajax');

        self::assertResponseRedirects('/login');
    }
}
