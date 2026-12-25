<?php

/*
 * Что это: Обработчик ошибок REST API (ЛР 8).
 * Что делает: Превращает любую ошибку в /api в JSON {type, title, status, detail, errors} и не раскрывает
 *   stack trace.
 */

declare(strict_types=1);

namespace App\Api;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Единый формат ошибок для /api: любое исключение превращается в JSON
 * {type, title, status, detail, errors}. Stack trace и текст внутренних ошибок клиенту не отдаются.
 *
 * Приоритет 0: firewall (приоритет 1) успевает обработать вход гостя и AccessDeniedException,
 * а ErrorListener Symfony (−128) уже не нужен — ответ готов.
 */
final readonly class ApiExceptionSubscriber implements EventSubscriberInterface
{
    private const array GENERIC = [
        401 => 'Нужно войти в систему.',
        403 => 'Недостаточно прав для этой операции.',
        404 => 'Ресурс не найден.',
        405 => 'Метод не поддерживается для этого адреса.',
    ];

    public function __construct(private LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', 0]];
    }

    public static function isApiPath(string $path): bool
    {
        return preg_match('#^/api(/|$)#', $path) === 1 && !str_starts_with($path, '/api/doc');
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!self::isApiPath($event->getRequest()->getPathInfo())) {
            return;
        }

        $e = $event->getThrowable();
        $headers = [];
        $errors = [];
        $type = 'about:blank';

        if ($e instanceof ApiProblemException) {
            $status = $e->getStatusCode();
            $detail = $e->getMessage();
            $errors = $e->errors;
            $type = $e->type;
            $headers = $e->getHeaders();
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            // Стандартные тексты Symfony («Access Denied.», «No route found for …») заменяем понятными
            $detail = self::GENERIC[$status] ?? ($e->getMessage() !== '' ? $e->getMessage() : (Response::$statusTexts[$status] ?? 'Ошибка'));
            $headers = $e->getHeaders();
        } elseif ($e instanceof AccessDeniedException) {
            $status = Response::HTTP_FORBIDDEN;
            $detail = 'Недостаточно прав.';
        } else {
            // Неожиданная ошибка: подробности — только в лог сервера
            $this->logger->error('API: необработанное исключение', ['exception' => $e]);
            $status = Response::HTTP_INTERNAL_SERVER_ERROR;
            $detail = 'Внутренняя ошибка сервера.';
        }

        // Тексты 5xx от HttpException тоже не раскрываем
        if ($status >= 500) {
            $detail = 'Внутренняя ошибка сервера.';
        }

        $event->setResponse(self::problem($status, $detail, $errors, $type, $headers));
    }

    /**
     * @param list<array{field: string, message: string}> $errors
     * @param array<string, string>                       $headers
     */
    public static function problem(int $status, string $detail, array $errors = [], string $type = 'about:blank', array $headers = []): JsonResponse
    {
        $response = new JsonResponse([
            'type' => $type,
            'title' => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'detail' => $detail,
            'errors' => $errors,
        ], $status, ['Content-Type' => 'application/problem+json'] + $headers);
        $response->setEncodingOptions($response->getEncodingOptions() | JSON_UNESCAPED_UNICODE);

        return $response;
    }
}
