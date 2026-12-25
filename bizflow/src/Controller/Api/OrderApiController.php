<?php

/*
 * Что это: REST API заказов (ЛР 8).
 * Что делает: Список, просмотр, создание, смена статуса и удаление заказов; права проверяет SalesOrderVoter.
 */

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\ApiProblemException;
use App\Api\ApiRequestDecoder;
use App\Api\Dto\ChangeOrderStatusRequest;
use App\Api\Dto\CreateOrderRequest;
use App\Api\ListQuery;
use App\Api\OrderRequestMapper;
use App\Entity\OrderStatus;
use App\Entity\SalesOrder;
use App\Entity\User;
use App\Exception\InvalidStatusTransitionException;
use App\Repository\SalesOrderRepository;
use App\Security\Voter\SalesOrderVoter;
use App\Service\OrderService;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[OA\Tag(name: 'Заказы подписок')]
#[IsGranted('ROLE_SALES')]
final class OrderApiController extends AbstractApiController
{
    private const array READ = ['order:read'];

    public function __construct(
        private readonly SalesOrderRepository $orders,
        private readonly OrderService $orderService,
        private readonly OrderRequestMapper $mapper,
        private readonly ApiRequestDecoder $decoder,
    ) {
    }

    /**
     * Список заказов.
     *
     * Постранично, с поиском по номеру заказа и имени клиента и фильтром по статусу.
     */
    #[Route('/api/orders', name: 'api_order_list', methods: ['GET'])]
    #[OA\Parameter(ref: '#/components/parameters/page')]
    #[OA\Parameter(ref: '#/components/parameters/limit')]
    #[OA\Parameter(ref: '#/components/parameters/search')]
    #[OA\Parameter(name: 'status', in: 'query', description: 'Фильтр по статусу', schema: new OA\Schema(type: 'string', enum: ['new', 'confirmed', 'paid', 'shipped', 'completed', 'cancelled']))]
    #[OA\Parameter(name: 'sort', in: 'query', description: 'id, createdAt, number; «-» — по убыванию', schema: new OA\Schema(type: 'string', default: '-createdAt'))]
    #[OA\Response(response: 200, description: 'Страница заказов', content: new OA\JsonContent(properties: [
        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: new Model(type: SalesOrder::class, groups: self::READ))),
        new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
    ]))]
    #[OA\Response(ref: '#/components/responses/BadRequest', response: 400)]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[Security(name: 'session')]
    public function list(Request $request): Response
    {
        $statuses = array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());
        $query = ListQuery::fromRequest($request, SalesOrderRepository::API_SORT_FIELDS, '-createdAt', $statuses);
        [$items, $total] = $this->orders->apiPage($query);

        return $this->respondList($items, $query->meta($total), self::READ);
    }

    /**
     * Заказ по id с позициями.
     */
    #[Route('/api/orders/{id}', name: 'api_order_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    #[OA\Parameter(ref: '#/components/parameters/id')]
    #[OA\Response(response: 200, description: 'Заказ', content: new Model(type: SalesOrder::class, groups: self::READ))]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[OA\Response(ref: '#/components/responses/NotFound', response: 404)]
    #[Security(name: 'session')]
    public function show(int $id): Response
    {
        $order = $this->orders->findWithItems($id) ?? throw $this->notFound(sprintf('Заказ %d не найден.', $id));
        $this->denyAccessUnlessGranted(SalesOrderVoter::VIEW, $order);

        return $this->respond($order, Response::HTTP_OK, self::READ);
    }

    /**
     * Оформить заказ подписки.
     *
     * Скидку считает PricingService, номер — OrderNumberGenerator (как при оформлении на сайте).
     * В ответе — созданный заказ с id и номером, адрес — в заголовке Location.
     */
    #[Route('/api/orders', name: 'api_order_create', methods: ['POST'])]
    #[OA\RequestBody(required: true, content: new Model(type: CreateOrderRequest::class))]
    #[OA\Response(response: 201, description: 'Заказ создан', content: new Model(type: SalesOrder::class, groups: self::READ))]
    #[OA\Response(ref: '#/components/responses/BadRequest', response: 400)]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[OA\Response(ref: '#/components/responses/UnsupportedMediaType', response: 415)]
    #[OA\Response(ref: '#/components/responses/ValidationError', response: 422)]
    #[Security(name: 'session')]
    public function create(Request $request, #[CurrentUser] User $user): Response
    {
        $dto = $this->decoder->decode($request, CreateOrderRequest::class);
        $order = $this->orderService->create($this->mapper->toNewOrderData($dto), $user);

        return $this->respond($order, Response::HTTP_CREATED, self::READ, [
            'Location' => $this->generateUrl('api_order_show', ['id' => $order->getId()]),
        ]);
    }

    /**
     * Сменить статус заказа.
     *
     * Разрешены переходы new → confirmed → paid → shipped → completed и отмена из new и confirmed.
     * Нужна роль ROLE_MANAGER.
     */
    #[Route('/api/orders/{id}/status', name: 'api_order_status', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['PATCH'])]
    #[OA\Parameter(ref: '#/components/parameters/id')]
    #[OA\RequestBody(required: true, content: new Model(type: ChangeOrderStatusRequest::class))]
    #[OA\Response(response: 200, description: 'Заказ с новым статусом', content: new Model(type: SalesOrder::class, groups: self::READ))]
    #[OA\Response(ref: '#/components/responses/BadRequest', response: 400)]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[OA\Response(ref: '#/components/responses/NotFound', response: 404)]
    #[OA\Response(ref: '#/components/responses/Conflict', response: 409)]
    #[OA\Response(ref: '#/components/responses/UnsupportedMediaType', response: 415)]
    #[OA\Response(ref: '#/components/responses/ValidationError', response: 422)]
    #[Security(name: 'session')]
    public function changeStatus(Request $request, int $id, #[CurrentUser] User $user): Response
    {
        $order = $this->find($id);
        $this->denyAccessUnlessGranted(SalesOrderVoter::CHANGE_STATUS, $order);
        $dto = $this->decoder->decode($request, ChangeOrderStatusRequest::class);

        try {
            $this->orderService->changeStatus($order, $dto->toStatus(), $user);
        } catch (InvalidStatusTransitionException $e) {
            throw ApiProblemException::conflict($e->getMessage(), 'status');
        }

        return $this->respond($order, Response::HTTP_OK, self::READ);
    }

    /**
     * Удалить заказ.
     *
     * Только новый или отменённый заказ, роль ROLE_MANAGER.
     */
    #[Route('/api/orders/{id}', name: 'api_order_delete', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['DELETE'])]
    #[OA\Parameter(ref: '#/components/parameters/id')]
    #[OA\Response(response: 204, description: 'Заказ удалён, тела ответа нет')]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[OA\Response(ref: '#/components/responses/NotFound', response: 404)]
    #[Security(name: 'session')]
    public function delete(int $id): Response
    {
        $order = $this->find($id);
        $this->denyAccessUnlessGranted(SalesOrderVoter::DELETE, $order);
        $this->orderService->delete($order);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    private function find(int $id): SalesOrder
    {
        return $this->orders->find($id) ?? throw $this->notFound(sprintf('Заказ %d не найден.', $id));
    }
}
