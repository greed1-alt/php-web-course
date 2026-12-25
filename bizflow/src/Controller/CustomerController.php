<?php

/*
 * Что это: Страницы клиентов.
 * Что делает: Список с поиском и сортировкой, карточка клиента с заказами, создание и редактирование через
 *   форму.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Customer;
use App\Form\CustomerType;
use App\Repository\CustomerRepository;
use App\Repository\SalesOrderRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Тонкий контроллер: HTTP и форма. Доступ — ROLE_SALES и выше. */
#[IsGranted('ROLE_SALES')]
final class CustomerController extends AbstractController
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly SalesOrderRepository $orders,
    ) {
    }

    #[Route('/customers', name: 'customer_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query->get('search', ''));
        if (mb_strlen($search) > 100) {
            throw new BadRequestHttpException('Строка поиска не длиннее 100 символов.');
        }

        $sort = (string) $request->query->get('sort', 'id');
        if (!in_array($sort, CustomerRepository::SORT_FIELDS, true)) {
            throw new BadRequestHttpException('Сортировка возможна только по: ' . implode(', ', CustomerRepository::SORT_FIELDS) . '.');
        }

        $limit = filter_var($request->query->get('limit', '50'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 50],
        ]);
        if ($limit === false) {
            throw new BadRequestHttpException('Параметр limit должен быть целым числом от 1 до 50.');
        }

        $filter = (string) $request->query->get('filter', 'all');
        if (!array_key_exists($filter, CustomerRepository::FILTERS)) {
            throw new BadRequestHttpException('Фильтр: ' . implode(', ', array_keys(CustomerRepository::FILTERS)) . '.');
        }

        return $this->render('customer/index.html.twig', [
            'customers' => $this->customers->search($search, $sort, $limit, $filter),
            'search' => $search,
            'sort' => $sort,
            'filter' => $filter,
            'filters' => CustomerRepository::FILTERS,
        ]);
    }

    #[Route('/customers/new', name: 'customer_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $customer = new Customer();
        $form = $this->createForm(CustomerType::class, $customer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->customers->save($customer);
            $this->addFlash('success', sprintf('Клиент «%s» создан.', $customer->getName()));

            return $this->redirectToRoute('customer_show', ['id' => $customer->getId()]);
        }

        return $this->render('customer/new.html.twig', ['form' => $form]);
    }

    #[Route('/customers/{id}', name: 'customer_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function show(int $id): Response
    {
        $customer = $this->findOr404($id);

        return $this->render('customer/show.html.twig', [
            'customer' => $customer,
            'orders' => $this->orders->findByCustomer($customer), // заказы + позиции одним запросом
        ]);
    }

    #[Route('/customers/{id}/edit', name: 'customer_edit', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $customer = $this->findOr404($id);
        $form = $this->createForm(CustomerType::class, $customer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->customers->save($customer);
            $this->addFlash('success', 'Изменения сохранены.');

            return $this->redirectToRoute('customer_show', ['id' => $id]);
        }

        return $this->render('customer/edit.html.twig', ['form' => $form, 'customer' => $customer]);
    }

    private function findOr404(int $id): Customer
    {
        return $this->customers->find($id)
            ?? throw $this->createNotFoundException(sprintf('Клиент %d не найден.', $id));
    }
}
