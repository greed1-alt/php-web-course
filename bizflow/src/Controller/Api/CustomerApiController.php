<?php

/*
 * Что это: REST API клиентов (ЛР 8, 10).
 * Что делает: GET список и один клиент, POST создание с проверкой CSRF-токена, PATCH изменение; ответы в JSON,
 *   описание в OpenAPI.
 */

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\ApiProblemException;
use App\Api\ApiRequestDecoder;
use App\Api\Dto\CreateCustomerRequest;
use App\Api\Dto\UpdateCustomerRequest;
use App\Api\ListQuery;
use App\Entity\Customer;
use App\Exception\DuplicateCustomerEmailException;
use App\Repository\CustomerRepository;
use App\Service\CustomerService;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[OA\Tag(name: 'Клиенты')]
#[IsGranted('ROLE_SALES')]
final class CustomerApiController extends AbstractApiController
{
    private const array READ = ['customer:read'];

    /** Id CSRF-токена для создания клиента со страницы /sandbox/ajax (ЛР 10); токен хранится в сессии. */
    public const string CSRF_CREATE = 'ajax_customer_create';

    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly CustomerService $customerService,
        private readonly ApiRequestDecoder $decoder,
    ) {
    }

    /**
     * Список клиентов.
     *
     * Постранично, с поиском по имени, email и компании.
     */
    #[Route('/api/customers', name: 'api_customer_list', methods: ['GET'])]
    #[OA\Parameter(ref: '#/components/parameters/page')]
    #[OA\Parameter(ref: '#/components/parameters/limit')]
    #[OA\Parameter(ref: '#/components/parameters/search')]
    #[OA\Parameter(name: 'sort', in: 'query', description: 'id, name, email, createdAt; «-» — по убыванию', schema: new OA\Schema(type: 'string', default: 'id', example: '-createdAt'))]
    #[OA\Response(response: 200, description: 'Страница клиентов', content: new OA\JsonContent(properties: [
        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: new Model(type: Customer::class, groups: self::READ))),
        new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
    ]))]
    #[OA\Response(ref: '#/components/responses/BadRequest', response: 400)]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[Security(name: 'session')]
    public function list(Request $request): Response
    {
        $query = ListQuery::fromRequest($request, CustomerRepository::API_SORT_FIELDS, 'id');
        [$items, $total] = $this->customers->apiPage($query);

        return $this->respondList($items, $query->meta($total), self::READ);
    }

    /**
     * Клиент по id.
     */
    #[Route('/api/customers/{id}', name: 'api_customer_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    #[OA\Parameter(ref: '#/components/parameters/id')]
    #[OA\Response(response: 200, description: 'Клиент', content: new Model(type: Customer::class, groups: self::READ))]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[OA\Response(ref: '#/components/responses/NotFound', response: 404)]
    #[Security(name: 'session')]
    public function show(int $id): Response
    {
        return $this->respond($this->find($id), Response::HTTP_OK, self::READ);
    }

    /**
     * Создать клиента.
     *
     * Лишние поля запрещены; email уникален. API работает в сессии сайта, поэтому нужен CSRF-токен
     * в заголовке X-CSRF-Token: его выдаёт страница /sandbox/ajax (атрибут data-csrf-token формы).
     */
    #[Route('/api/customers', name: 'api_customer_create', methods: ['POST'])]
    #[OA\Parameter(name: 'X-CSRF-Token', in: 'header', required: true, description: 'CSRF-токен ajax_customer_create из той же сессии', schema: new OA\Schema(type: 'string'))]
    #[OA\RequestBody(required: true, content: new Model(type: CreateCustomerRequest::class))]
    #[OA\Response(response: 201, description: 'Клиент создан; адрес — в заголовке Location', content: new Model(type: Customer::class, groups: self::READ))]
    #[OA\Response(ref: '#/components/responses/BadRequest', response: 400)]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(response: 403, description: 'Нет роли или недействительный CSRF-токен', content: new OA\JsonContent(ref: '#/components/schemas/ApiError'))]
    #[OA\Response(ref: '#/components/responses/Conflict', response: 409)]
    #[OA\Response(ref: '#/components/responses/UnsupportedMediaType', response: 415)]
    #[OA\Response(ref: '#/components/responses/ValidationError', response: 422)]
    #[Security(name: 'session')]
    public function create(Request $request): Response
    {
        // ЛР 10: до любых изменений данных — проверка CSRF-токена из заголовка
        if (!$this->isCsrfTokenValid(self::CSRF_CREATE, (string) $request->headers->get('X-CSRF-Token'))) {
            throw new ApiProblemException(Response::HTTP_FORBIDDEN, 'Недействительный CSRF-токен.', [], '/api/problems/csrf');
        }

        $dto = $this->decoder->decode($request, CreateCustomerRequest::class);
        try {
            $customer = $this->customerService->create($dto);
        } catch (DuplicateCustomerEmailException $e) {
            throw ApiProblemException::conflict($e->getMessage(), 'email');
        }

        return $this->respond($customer, Response::HTTP_CREATED, self::READ, [
            'Location' => $this->generateUrl('api_customer_show', ['id' => $customer->getId()]),
        ]);
    }

    /**
     * Изменить клиента.
     *
     * Частичное обновление: меняются только переданные поля.
     */
    #[Route('/api/customers/{id}', name: 'api_customer_update', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['PATCH'])]
    #[OA\Parameter(ref: '#/components/parameters/id')]
    #[OA\RequestBody(required: true, content: new Model(type: UpdateCustomerRequest::class))]
    #[OA\Response(response: 200, description: 'Клиент после изменения', content: new Model(type: Customer::class, groups: self::READ))]
    #[OA\Response(ref: '#/components/responses/BadRequest', response: 400)]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[OA\Response(ref: '#/components/responses/NotFound', response: 404)]
    #[OA\Response(ref: '#/components/responses/Conflict', response: 409)]
    #[OA\Response(ref: '#/components/responses/UnsupportedMediaType', response: 415)]
    #[OA\Response(ref: '#/components/responses/ValidationError', response: 422)]
    #[Security(name: 'session')]
    public function update(Request $request, int $id): Response
    {
        $customer = $this->find($id);
        $dto = $this->decoder->decode($request, UpdateCustomerRequest::class);
        try {
            $this->customerService->update($customer, $dto);
        } catch (DuplicateCustomerEmailException $e) {
            throw ApiProblemException::conflict($e->getMessage(), 'email');
        }

        return $this->respond($customer, Response::HTTP_OK, self::READ);
    }

    private function find(int $id): Customer
    {
        return $this->customers->find($id) ?? throw $this->notFound(sprintf('Клиент %d не найден.', $id));
    }
}
