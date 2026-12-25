<?php

/*
 * Что это: REST API каталога (ЛР 8).
 * Что делает: Список и карточка тарифа или услуги без внутренних полей вроде себестоимости.
 */

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\ListQuery;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Nelmio\ApiDocBundle\Attribute\Model;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Каталог только для чтения. Себестоимость (costCents) — внутреннее поле, в API не отдаётся. */
#[OA\Tag(name: 'Тарифы и услуги')]
#[IsGranted('ROLE_SALES')]
final class ProductApiController extends AbstractApiController
{
    private const array READ = ['product:read'];

    public function __construct(private readonly ProductRepository $products)
    {
    }

    /**
     * Каталог тарифов, модулей и услуг.
     */
    #[Route('/api/products', name: 'api_product_list', methods: ['GET'])]
    #[OA\Parameter(ref: '#/components/parameters/page')]
    #[OA\Parameter(ref: '#/components/parameters/limit')]
    #[OA\Parameter(ref: '#/components/parameters/search')]
    #[OA\Parameter(name: 'status', in: 'query', description: 'active — в продаже, inactive — снят с продажи', schema: new OA\Schema(type: 'string', enum: ['active', 'inactive']))]
    #[OA\Parameter(name: 'sort', in: 'query', description: 'id, name, sku, priceCents; «-» — по убыванию', schema: new OA\Schema(type: 'string', default: 'id'))]
    #[OA\Response(response: 200, description: 'Страница каталога', content: new OA\JsonContent(properties: [
        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: new Model(type: Product::class, groups: self::READ))),
        new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
    ]))]
    #[OA\Response(ref: '#/components/responses/BadRequest', response: 400)]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[Security(name: 'session')]
    public function list(Request $request): Response
    {
        $query = ListQuery::fromRequest($request, ProductRepository::API_SORT_FIELDS, 'id', ['active', 'inactive']);
        [$items, $total] = $this->products->apiPage($query);

        return $this->respondList($items, $query->meta($total), self::READ);
    }

    /**
     * Тариф или услуга по id.
     */
    #[Route('/api/products/{id}', name: 'api_product_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    #[OA\Parameter(ref: '#/components/parameters/id')]
    #[OA\Response(response: 200, description: 'Товар', content: new Model(type: Product::class, groups: self::READ))]
    #[OA\Response(ref: '#/components/responses/Unauthorized', response: 401)]
    #[OA\Response(ref: '#/components/responses/Forbidden', response: 403)]
    #[OA\Response(ref: '#/components/responses/NotFound', response: 404)]
    #[Security(name: 'session')]
    public function show(int $id): Response
    {
        $product = $this->products->find($id) ?? throw $this->notFound(sprintf('Товар %d не найден.', $id));

        return $this->respond($product, Response::HTTP_OK, self::READ);
    }
}
