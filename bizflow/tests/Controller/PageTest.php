<?php

/*
 * Что это: Тест общих страниц.
 * Что делает: Главная страница, /health, ответ 404, маршруты из YAML и PHP, безопасный /request-info.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

/** Публичные страницы из ЛР 3–4: доступны без входа. */
#[Group('pages')]
final class PageTest extends WebTestCase
{
    public function testHomePageUsesLayout(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[href="/css/frontend-basics.css"]');
        self::assertSelectorExists('link[rel="icon"][href="/img/parsimony-mark.svg"]');
        self::assertSelectorTextContains('.brand', 'Parsimony');
        self::assertSelectorTextContains('nav', 'Главная');
        // гостю не показываются разделы, к которым у него нет доступа
        self::assertSelectorTextNotContains('nav', 'Клиенты');
        self::assertSelectorTextContains('.user-bar', 'Войти');
        self::assertSelectorTextContains('.user-bar', 'Регистрация');
    }

    public function testHealthReturnsJson(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
    }

    public function testUnknownUrlReturns404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/unknown-url');

        self::assertResponseStatusCodeSame(404);
    }

    public function testYamlAndPhpRoutes(): void
    {
        $client = static::createClient();
        $client->request('GET', '/about');
        self::assertRouteSame('about');
        $client->request('GET', '/version');
        self::assertRouteSame('version');
    }

    public function testRequestInfoHasNoSensitiveHeaders(): void
    {
        $client = static::createClient();
        $client->request('GET', '/request-info?a=1', server: [
            'HTTP_USER_AGENT' => 'PHPUnit',
            'HTTP_COOKIE' => 'PHPSESSID=secret',
            'HTTP_AUTHORIZATION' => 'Bearer secret',
        ]);

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('secret', (string) $client->getResponse()->getContent());
    }
}
