<?php

/*
 * Что это: Профиль пользователя (ЛР 6).
 * Что делает: Показывает данные вошедшего пользователя, его роли, последние заказы и сохранённый в сессии
 *   период.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\SalesOrderRepository;
use App\Service\DashboardService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ProfileController extends AbstractController
{
    /** Только собственный профиль: id в адресе нет, пользователь берётся из токена. */
    #[Route('/profile', name: 'app_profile', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function show(#[CurrentUser] User $user, Request $request, SalesOrderRepository $orders): Response
    {
        $session = $request->getSession();
        $period = (string) $session->get(HomeController::SESSION_PERIOD, 'all');

        return $this->render('profile/index.html.twig', [
            'user' => $user,
            'myOrders' => $this->isGranted('ROLE_SALES') ? $orders->findByCreator($user) : [],
            'sessionPeriod' => DashboardService::PERIODS[$period] ?? DashboardService::PERIODS['all'],
            'sessionStatus' => $session->get(OrderController::SESSION_STATUS),
        ]);
    }
}
