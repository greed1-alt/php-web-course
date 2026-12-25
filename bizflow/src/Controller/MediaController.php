<?php

/*
 * Что это: Изображения товаров (ЛР 9).
 * Что делает: Принимает загрузку, отдаёт оригинал или миниатюру и удаляет изображение; с файлами работает
 *   только через MediaStorage.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Media;
use App\Entity\User;
use App\Form\MediaUploadType;
use App\Media\InvalidImageException;
use App\Media\MediaStorage;
use App\Media\MediaStorageException;
use App\Repository\MediaRepository;
use App\Repository\ProductRepository;
use App\Security\Voter\MediaVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Изображения товаров. С файлами контроллер не работает — только через MediaStorage. */
#[IsGranted('ROLE_SALES')]
final class MediaController extends AbstractController
{
    public function __construct(
        private readonly MediaStorage $storage,
        private readonly MediaRepository $media,
        private readonly ProductRepository $products,
    ) {
    }

    #[Route('/products/{id}/media', name: 'product_media_upload', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function upload(Request $request, int $id, #[CurrentUser] User $user): Response
    {
        $product = $this->products->find($id) ?? throw $this->createNotFoundException('Товар не найден.');
        $form = $this->createForm(MediaUploadType::class, null, [
            'action' => $this->generateUrl('product_media_upload', ['id' => $id]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $media = $this->storage->store($form->get('file')->getData(), $product, $user);
                $this->addFlash('success', sprintf('Изображение «%s» загружено (%d×%d).', $media->getOriginalName(), $media->getWidth(), $media->getHeight()));

                return $this->redirectToRoute('product_show', ['id' => $id]);
            } catch (InvalidImageException $e) {
                $form->get('file')->addError(new FormError($e->getMessage()));
            } catch (MediaStorageException) {
                $form->addError(new FormError('Не удалось сохранить файл. Попробуйте ещё раз.'));
            }
        }

        // Ошибка проверки или хранилища: страница товара с сообщением у поля, код 422
        return $this->render('product/show.html.twig', [
            'product' => $product,
            'media' => $this->media->findForProduct($product),
            'uploadForm' => $form,
        ], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_BAD_REQUEST));
    }

    /** Оригинал или ?variant=thumb — миниатюра. Тип ответа — из БД (проверен при загрузке), браузер не угадывает. */
    #[Route('/media/{id}', name: 'media_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function show(Request $request, int $id): Response
    {
        $media = $this->find($id);
        $this->denyAccessUnlessGranted(MediaVoter::VIEW, $media);
        $thumbnail = $request->query->get('variant') === 'thumb';

        try {
            $stream = $this->storage->readStream($media, $thumbnail);
        } catch (MediaStorageException) {
            throw $this->createNotFoundException('Файл изображения не найден.');
        }

        $response = new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        });
        $response->headers->set('Content-Type', $media->getMimeType());
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_INLINE,
            $media->getOriginalName(),
            'image.' . pathinfo($media->getStorageKey(), PATHINFO_EXTENSION),
        ));
        $response->setPrivate();
        $response->setMaxAge(3600);

        return $response;
    }

    /** Удаление из JavaScript: fetch(url, {method: 'DELETE', headers: {'X-CSRF-Token': …}}) → 204. */
    #[Route('/media/{id}', name: 'media_delete', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['DELETE'])]
    public function delete(Request $request, int $id): Response
    {
        $media = $this->find($id);
        $this->denyAccessUnlessGranted(MediaVoter::DELETE, $media); // сначала права, потом CSRF
        if (!$this->isCsrfTokenValid('delete-media-' . $id, (string) $request->headers->get('X-CSRF-Token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен.');
        }

        $this->storage->delete($media);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    private function find(int $id): Media
    {
        return $this->media->find($id) ?? throw $this->createNotFoundException('Изображение не найдено.');
    }
}
