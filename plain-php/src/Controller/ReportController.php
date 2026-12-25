<?php

/*
 * Что это: Контроллер отчётов (ЛР 2).
 * Что делает: Выполняет отчётные запросы через репозиторий и отдаёт результаты в JSON.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\ReportRepositoryInterface;

final class ReportController
{
    public function __construct(
        private readonly ReportRepositoryInterface $reports,
        private readonly string $driver,
    ) {
    }

    /** GET /reports */
    public function index(Request $request): Response
    {
        return Response::json([
            'driver' => $this->driver,
            'customers_without_orders' => $this->reports->customersWithoutOrders(),
            'top_5_by_turnover' => $this->reports->topCustomers(5),
        ]);
    }
}
