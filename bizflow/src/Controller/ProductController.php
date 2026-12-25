<?php

/*
 * Что это: Страницы каталога тарифов и услуг.
 * Что делает: Список, карточка товара с изображениями, создание и редактирование товара руководителем.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Product;
use App\Form\Model\ProductData;
use App\Form\MediaUploadType;
use App\Form\ProductType;
use App\Repository\MediaRepository;
use App\Repository\ProductRepository;
use App\Service\ProductService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly ProductService $productService,
        private readonly MediaRepository $media,
    ) {
    }

    #[Route('/products', name: 'product_index', methods: ['GET'])]
    #[IsGranted('ROLE_SALES')]
    public function index(): Response
    {
        return $this->render('product/index.html.twig', ['products' => $this->products->findAllOrdered()]);
    }

    /** Карточка товара с изображениями; менеджер видит форму загрузки (ЛР 9). */
    #[Route('/products/{id}', name: 'product_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    #[IsGranted('ROLE_SALES')]
    public function show(int $id): Response
    {
        $product = $this->products->find($id) ?? throw $this->createNotFoundException('Товар не найден.');
        $uploadForm = $this->isGranted('ROLE_MANAGER')
            ? $this->createForm(MediaUploadType::class, null, ['action' => $this->generateUrl('product_media_upload', ['id' => $id])])
            : null;

        return $this->render('product/show.html.twig', [
            'product' => $product,
            'media' => $this->media->findForProduct($product),
            'uploadForm' => $uploadForm,
        ]);
    }

    #[Route('/products/new', name: 'product_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function new(Request $request): Response
    {
        $data = new ProductData();
        $form = $this->createForm(ProductType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->checkSkuIsFree($form, $data, null);
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $product = $this->productService->create($data);
            $this->addFlash('success', sprintf('Товар «%s» добавлен.', $product->getName()));

            return $this->redirectToRoute('product_index');
        }

        return $this->render('product/form.html.twig', ['form' => $form, 'title' => 'Новый товар']);
    }

    #[Route('/products/{id}/edit', name: 'product_edit', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function edit(Request $request, int $id): Response
    {
        $product = $this->products->find($id) ?? throw $this->createNotFoundException('Товар не найден.');
        $data = ProductData::fromProduct($product);
        $form = $this->createForm(ProductType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->checkSkuIsFree($form, $data, $product);
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $this->productService->update($product, $data);
            $this->addFlash('success', 'Товар сохранён.');

            return $this->redirectToRoute('product_index');
        }

        return $this->render('product/form.html.twig', ['form' => $form, 'title' => 'Редактирование: ' . $product->getName()]);
    }

    /** Артикул уникален: ошибка показывается у поля (и делает форму невалидной), а не как 500 от базы. */
    private function checkSkuIsFree(FormInterface $form, ProductData $data, ?Product $current): void
    {
        if ($this->productService->isSkuTaken($data->sku, $current)) {
            $form->get('sku')->addError(new FormError('Товар с таким артикулом уже есть.'));
        }
    }
}
