<?php

/*
 * Что это: Страницы заказов.
 * Что делает: Список и карточка заказа, оформление, добавление позиций, пересчёт, подтверждение, смена
 *   статуса, ручная скидка и удаление через сервисы.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Entity\OrderStatus;
use App\Entity\SalesOrder;
use App\Entity\User;
use App\Exception\InvalidStatusTransitionException;
use App\Form\Model\NewOrderData;
use App\Form\NewOrderType;
use App\Repository\ProductRepository;
use App\Repository\SalesOrderRepository;
use App\Security\Voter\SalesOrderVoter;
use App\Service\OrderService;
use App\Service\PricingService;
use App\Service\ProfitabilityService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Весь контроллер — только для ROLE_SALES и выше; действия над заказом дополнительно проверяет SalesOrderVoter. */
#[IsGranted('ROLE_SALES')]
final class OrderController extends AbstractController
{
    public const int PER_PAGE = 10;

    /** Ключ сессии: последний выбранный фильтр по статусу. */
    public const string SESSION_STATUS = 'orders_status';

    public function __construct(
        private readonly SalesOrderRepository $orders,
        private readonly OrderService $orderService,
        private readonly PricingService $pricing,
        private readonly ProfitabilityService $profitability,
        private readonly ProductRepository $products,
    ) {
    }

    #[Route('/orders', name: 'order_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $page = filter_var($request->query->get('page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page === false) {
            throw new BadRequestHttpException('Параметр page должен быть целым числом от 1.');
        }

        // ?status=… меняет фильтр и запоминает его в сессии, ?status=all сбрасывает
        $session = $request->getSession();
        if ($request->query->has('status')) {
            $value = (string) $request->query->get('status');
            if ($value === '' || $value === 'all') {
                $session->remove(self::SESSION_STATUS);
            } else {
                $chosen = OrderStatus::tryFrom($value) ?? throw new BadRequestHttpException('Недопустимый статус заказа.');
                $session->set(self::SESSION_STATUS, $chosen->value);
            }
        }
        $status = OrderStatus::tryFrom((string) $session->get(self::SESSION_STATUS, ''));

        $orders = $this->orders->paginate($page, self::PER_PAGE, $status);
        $pages = max(1, (int) ceil(count($orders) / self::PER_PAGE));
        if ($page > $pages) {
            throw $this->createNotFoundException('Такой страницы нет.');
        }

        return $this->render('order/index.html.twig', [
            'orders' => $orders,
            'total' => count($orders),
            'page' => $page,
            'pages' => $pages,
            'status' => $status,
            'statuses' => OrderStatus::cases(),
            'pageParams' => $status ? ['status' => $status->value] : [],
        ]);
    }

    #[Route('/orders/new', name: 'order_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $form = $this->createForm(NewOrderType::class, NewOrderData::withEmptyLines());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $order = $this->orderService->create($form->getData(), $user);
            $this->addFlash('success', sprintf('Заказ %s создан.', $order->getNumber()));

            return $this->redirectToRoute('order_show', ['id' => $order->getId()]);
        }

        return $this->render('order/new.html.twig', ['form' => $form]);
    }

    #[Route('/orders/{id}', name: 'order_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function show(int $id): Response
    {
        $order = $this->orders->findWithItems($id)
            ?? throw $this->createNotFoundException(sprintf('Заказ %d не найден.', $id));
        $this->denyAccessUnlessGranted(SalesOrderVoter::VIEW, $order);

        return $this->render('order/show.html.twig', [
            'order' => $order,
            'maxDiscount' => $this->pricing->maxDiscountPercent(),
            // Себестоимость и прибыль — внутренние данные, их видит только руководитель (ЛР 12)
            'economics' => $this->isGranted('ROLE_MANAGER') ? $this->profitability->forOrder($order) : null,
            'products' => $this->isGranted(SalesOrderVoter::EDIT, $order) && $order->getStatus() === OrderStatus::New
                ? $this->products->findBy(['active' => true], ['name' => 'ASC'])
                : [],
        ]);
    }

    #[Route('/orders/{id}/status', name: 'order_status', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function changeStatus(Request $request, int $id, #[CurrentUser] User $user): Response
    {
        $order = $this->find($id);
        $this->denyAccessUnlessGranted(SalesOrderVoter::CHANGE_STATUS, $order); // сначала права, потом CSRF
        $this->checkCsrf($request, 'order-status-' . $id);

        $status = OrderStatus::tryFrom((string) $request->request->get('status'))
            ?? throw new BadRequestHttpException('Недопустимый статус заказа.');
        try {
            $this->orderService->changeStatus($order, $status, $user);
            $this->addFlash('success', sprintf('Статус изменён: %s.', $status->label()));
        } catch (InvalidStatusTransitionException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('order_show', ['id' => $id]);
    }

    /** Продавец подтверждает свой новый заказ (new → confirmed), ЛР 12. */
    #[Route('/orders/{id}/confirm', name: 'order_confirm', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function confirm(Request $request, int $id, #[CurrentUser] User $user): Response
    {
        $order = $this->find($id);
        $this->denyAccessUnlessGranted(SalesOrderVoter::CONFIRM, $order);
        $this->checkCsrf($request, 'order-confirm-' . $id);

        try {
            $this->orderService->changeStatus($order, OrderStatus::Confirmed, $user);
            $this->addFlash('success', 'Заказ подтверждён.');
        } catch (InvalidStatusTransitionException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('order_show', ['id' => $id]);
    }

    /** Добавить позицию в новый заказ; скидка пересчитывается (ЛР 12). */
    #[Route('/orders/{id}/items', name: 'order_add_item', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function addItem(Request $request, int $id): Response
    {
        $order = $this->find($id);
        $this->denyAccessUnlessGranted(SalesOrderVoter::EDIT, $order);
        $this->checkCsrf($request, 'order-add-item-' . $id);

        $product = $this->products->find((int) $request->request->get('product'))
            ?? throw new BadRequestHttpException('Выберите товар.');
        $quantity = filter_var($request->request->get('quantity'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($quantity === false) {
            throw new BadRequestHttpException('Количество — целое число от 1 до 1000.');
        }

        try {
            $quote = $this->orderService->addItem($order, $product, $quantity);
            $this->addFlash('success', sprintf('Добавлено: %s × %d. Скидка заказа — %d %%.', $product->getName(), $quantity, $quote->discountPercent));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('order_show', ['id' => $id]);
    }

    /** Пересчитать скидку по текущим правилам PricingService (ЛР 12). */
    #[Route('/orders/{id}/recalculate', name: 'order_recalculate', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function recalculate(Request $request, int $id): Response
    {
        $order = $this->find($id);
        $this->denyAccessUnlessGranted(SalesOrderVoter::EDIT, $order);
        $this->checkCsrf($request, 'order-recalculate-' . $id);

        try {
            $quote = $this->orderService->recalculate($order);
            $labels = array_map(static fn ($d) => sprintf('%s %d %%', $d->label, $d->percent), $quote->applied);
            $this->addFlash('success', sprintf('Скидка пересчитана: %d %%%s.', $quote->discountPercent, $labels === [] ? '' : ' (' . implode(', ', $labels) . ')'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('order_show', ['id' => $id]);
    }

    #[Route('/orders/{id}/discount', name: 'order_discount', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function changeDiscount(Request $request, int $id): Response
    {
        $order = $this->find($id);
        $this->denyAccessUnlessGranted(SalesOrderVoter::EDIT, $order);
        $this->checkCsrf($request, 'order-discount-' . $id);

        $max = $this->pricing->maxDiscountPercent();
        $percent = filter_var($request->request->get('discount'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => $max],
        ]);
        if ($percent === false) {
            throw new BadRequestHttpException(sprintf('Скидка должна быть целым числом от 0 до %d.', $max));
        }
        $quote = $this->orderService->changeManualDiscount($order, $percent);
        $this->addFlash('success', sprintf('Ручная скидка %d %% сохранена, итоговая скидка заказа — %d %%.', $percent, $quote->discountPercent)
            . ($quote->capped ? sprintf(' Сработал предел %d %%.', $max) : ''));

        return $this->redirectToRoute('order_show', ['id' => $id]);
    }

    #[Route('/orders/{id}/delete', name: 'order_delete', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function delete(Request $request, int $id): Response
    {
        $order = $this->find($id);
        $this->denyAccessUnlessGranted(SalesOrderVoter::DELETE, $order);
        $this->checkCsrf($request, 'delete-order-' . $id);

        $this->orderService->delete($order);
        $this->addFlash('success', sprintf('Заказ №%d удалён.', $id));

        return $this->redirectToRoute('order_index');
    }

    private function find(int $id): SalesOrder
    {
        return $this->orders->find($id) ?? throw $this->createNotFoundException(sprintf('Заказ %d не найден.', $id));
    }

    /** Изменяющие операции принимают только POST с CSRF-токеном из формы на странице заказа. */
    private function checkCsrf(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен.');
        }
    }
}
