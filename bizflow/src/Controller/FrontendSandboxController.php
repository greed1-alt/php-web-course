<?php

/*
 * Что это: Учебная AJAX-страница (ЛР 10).
 * Что делает: Открывает /sandbox/ajax для ROLE_SALES; сами данные страница получает из API.
 */

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Учебная AJAX-страница (ЛР 10). Только открывает страницу:
 * список клиентов и создание выполняют существующие API-контроллеры, со своими проверками прав.
 */
final class FrontendSandboxController extends AbstractController
{
    #[Route('/sandbox/ajax', name: 'sandbox_ajax', methods: ['GET'])]
    #[IsGranted('ROLE_SALES')]
    public function index(): Response
    {
        $response = $this->render('sandbox/ajax.html.twig');

        // В странице CSRF-токен сессии: её нельзя кэшировать ни браузеру, ни прокси
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
