<?php

/*
 * Что это: Тест /health (ЛР 11).
 * Что делает: Проверка базы данных, доступ без входа и отсутствие паролей, DSN, путей и версии PHP в ответе.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

/** /health (ЛР 11): приложение и БД, без утечки служебной информации. */
#[Group('deployment')]
final class HealthTest extends WebTestCase
{
    public function testHealthChecksDatabase(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');

        self::assertResponseIsSuccessful();
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('ok', $body['status']);
        self::assertSame(['app' => 'ok', 'database' => 'ok'], $body['checks']);
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    public function testHealthDoesNotDiscloseSecrets(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');
        $content = (string) $client->getResponse()->getContent();

        foreach (['mysql://', 'DATABASE_URL', 'password', 'APP_SECRET', 'Stack', '#0 ', PHP_VERSION] as $secret) {
            self::assertStringNotContainsString($secret, $content);
        }
        $projectDir = (string) static::getContainer()->getParameter('kernel.project_dir');
        self::assertStringNotContainsString(str_replace('\\', '\\\\', $projectDir), $content); // полный путь (в JSON \ экранируется)
        self::assertStringNotContainsString(str_replace('\\', '/', $projectDir), $content);
    }

    public function testHealthIsPublic(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health'); // без входа

        self::assertResponseStatusCodeSame(200);
    }
}
