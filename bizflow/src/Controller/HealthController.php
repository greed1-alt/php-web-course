<?php

/*
 * Что это: Служебные адреса в формате JSON.
 * Что делает: /health — проверка приложения и базы данных без секретов (ЛР 11), /version — версия,
 *   /request-info — безопасные сведения о запросе.
 */

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/** Служебные адреса. #[AsController] — чтобы Symfony брал контроллер из контейнера вместе с зависимостями. */
#[AsController]
final readonly class HealthController
{
    public function __construct(
        private Connection $db,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Проверка для балансировщика, мониторинга и deploy.sh (ЛР 11): приложение отвечает и БД доступна.
     * Наружу — только «ok/fail»: без версий, DSN, паролей, путей и stack trace. Подробности ошибки — в лог сервера.
     */
    #[Route('/health', name: 'health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        $database = 'ok';
        try {
            $this->db->executeQuery('SELECT 1')->fetchOne();
        } catch (\Throwable $e) {
            $database = 'fail';
            $this->logger->error('Health check: база данных недоступна', ['exception' => $e]);
        }

        $healthy = $database === 'ok';
        $response = new JsonResponse([
            'status' => $healthy ? 'ok' : 'fail',
            'checks' => ['app' => 'ok', 'database' => $database],
            'time' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ], $healthy ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** Маршрут описан PHP-конфигурацией: config/routes/lab03.php. Версию фреймворка не раскрываем (ЛР 11). */
    public function version(): JsonResponse
    {
        return new JsonResponse(['app' => 'Parsimony', 'version' => '1.0.0']);
    }

    /** Безопасная информация о запросе: без Cookie, Authorization и других чувствительных заголовков. */
    #[Route('/request-info', name: 'request_info', methods: ['GET'])]
    public function requestInfo(Request $request): JsonResponse
    {
        return new JsonResponse([
            'method' => $request->getMethod(),
            'path' => $request->getPathInfo(),
            'query' => (object) $request->query->all(), // пустой запрос -> {}, а не []
            'userAgent' => $request->headers->get('User-Agent', ''),
        ]);
    }
}
