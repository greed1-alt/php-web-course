<?php

/*
 * Что это: Главная страница, панель управления и «О проекте».
 * Что делает: Отдаёт главную, /about и /dashboard за 7/30/90 дней или свой период; период запоминается в
 *   сессии.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Service\DashboardService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HomeController extends AbstractController
{
    /** Ключ сессии: последний выбранный период dashboard. */
    public const string SESSION_PERIOD = 'dashboard_period';
    public const string SESSION_FROM = 'dashboard_from';
    public const string SESSION_TO = 'dashboard_to';

    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('home/index.html.twig');
    }

    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    #[IsGranted('ROLE_SALES')]
    public function dashboard(Request $request, DashboardService $dashboard): Response
    {
        // Период из адреса запоминается в сессии; без параметра берётся последний выбранный
        $session = $request->getSession();
        if ($request->query->has('period')) {
            $period = $request->query->getString('period');
            $from = $request->query->getString('from');
            $to = $request->query->getString('to');
        } else {
            $period = (string) $session->get(self::SESSION_PERIOD, 'all');
            $from = (string) $session->get(self::SESSION_FROM, '');
            $to = (string) $session->get(self::SESSION_TO, '');
        }

        if (!array_key_exists($period, DashboardService::PERIODS)) {
            throw new BadRequestHttpException('Неизвестный период.');
        }
        try {
            [$since, $until] = DashboardService::range($period, $from, $to);
        } catch (\InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        $session->set(self::SESSION_PERIOD, $period);
        $session->set(self::SESSION_FROM, $from);
        $session->set(self::SESSION_TO, $to);

        return $this->render('dashboard/index.html.twig', [
            'summary' => $dashboard->summary($since, $until),
            'period' => $period,
            'periods' => DashboardService::PERIODS,
            'from' => $from,
            'to' => $to,
        ]);
    }

    /** Маршрут описан в YAML: config/routes/lab03.yaml */
    public function about(): Response
    {
        return $this->render('home/about.html.twig');
    }
}
