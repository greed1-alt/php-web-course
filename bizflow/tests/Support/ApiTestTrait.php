<?php

/*
 * Что это: Помощники API-тестов (ЛР 8).
 * Что делает: Разбор JSON-ответа, проверка единого формата ошибок и отправка запроса с любым телом.
 */

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** Помощники для API-тестов: разбор JSON и проверка единого формата ошибок. */
trait ApiTestTrait
{
    /** @return array<string, mixed> */
    protected function json(KernelBrowser $client): array
    {
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /** Ответ — ошибка в формате {type, title, status, detail, errors}, без stack trace. */
    protected function assertProblem(KernelBrowser $client, int $status, ?string $field = null): array
    {
        self::assertResponseStatusCodeSame($status);
        self::assertStringStartsWith('application/problem+json', (string) $client->getResponse()->headers->get('Content-Type'));
        $problem = $this->json($client);
        self::assertSame(['type', 'title', 'status', 'detail', 'errors'], array_keys($problem));
        self::assertSame($status, $problem['status']);
        self::assertStringNotContainsString('#0 ', (string) $client->getResponse()->getContent()); // нет trace
        if ($field !== null) {
            self::assertContains($field, array_column($problem['errors'], 'field'));
        }

        return $problem;
    }

    /** Запрос с произвольным телом и Content-Type (для сломанного JSON и неверного типа). */
    protected function rawRequest(KernelBrowser $client, string $method, string $uri, string $body, string $contentType = 'application/json', array $server = []): void
    {
        $client->request($method, $uri, server: ['CONTENT_TYPE' => $contentType, 'HTTP_ACCEPT' => 'application/json'] + $server, content: $body);
    }

    /**
     * Заголовок с CSRF-токеном для POST /api/customers (ЛР 10). Токен берётся со страницы /sandbox/ajax —
     * в той же сессии, что и последующий запрос, как это делает браузер.
     *
     * @return array{HTTP_X_CSRF_TOKEN: string}
     */
    protected function csrf(KernelBrowser $client): array
    {
        $crawler = $client->request('GET', '/sandbox/ajax');
        self::assertResponseIsSuccessful();

        return ['HTTP_X_CSRF_TOKEN' => (string) $crawler->filter('#create-form')->attr('data-csrf-token')];
    }
}
