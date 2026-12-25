<?php

/*
 * Что это: Точка входа для неавторизованных (ЛР 8).
 * Что делает: Гостя на сайте перенаправляет на /login, а в API отвечает JSON с кодом 401.
 */

declare(strict_types=1);

namespace App\Security;

use App\Api\ApiExceptionSubscriber;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Что делать с гостем, которому нужен вход:
 * на страницах сайта — редирект на /login (как в ЛР 6), в API — JSON 401 в общем формате ошибок.
 */
final readonly class ApiAwareEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if (ApiExceptionSubscriber::isApiPath($request->getPathInfo())) {
            return ApiExceptionSubscriber::problem(Response::HTTP_UNAUTHORIZED, 'Нужно войти в систему: API использует ту же сессию, что и сайт.');
        }

        return new RedirectResponse($this->urls->generate('app_login'));
    }
}
