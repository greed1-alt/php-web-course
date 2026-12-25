<?php

/*
 * Что это: Управление пользователями (ЛР 6).
 * Что делает: Для администратора: список пользователей, изменение ролей и блокировки, удаление; себя удалить
 *   нельзя.
 */

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\UserAdminType;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Управление пользователями — только ROLE_ADMIN (и в access_control, и здесь). */
#[Route('/admin/users')]
#[IsGranted('ROLE_ADMIN')]
final class AdminUserController extends AbstractController
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    #[Route('', name: 'admin_user_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/user/index.html.twig', ['users' => $this->users->findAllOrdered()]);
    }

    #[Route('/{id}/edit', name: 'admin_user_edit', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id, #[CurrentUser] User $admin): Response
    {
        $user = $this->find($id);
        $form = $this->createForm(UserAdminType::class, $user);
        $form->handleRequest($request);

        // Администратор не может лишить прав или заблокировать сам себя
        if ($form->isSubmitted() && $user === $admin && (!in_array(User::ROLE_ADMIN, $user->getRoles(), true) || !$user->isActive())) {
            $form->addError(new FormError('Нельзя снять с себя роль администратора или заблокировать себя.'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->users->save($user);
            $this->addFlash('success', sprintf('Пользователь %s сохранён.', $user->getEmail()));

            return $this->redirectToRoute('admin_user_index');
        }

        return $this->render('admin/user/edit.html.twig', ['form' => $form, 'user' => $user]);
    }

    #[Route('/{id}/delete', name: 'admin_user_delete', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function delete(Request $request, int $id, #[CurrentUser] User $admin): Response
    {
        $user = $this->find($id);
        if (!$this->isCsrfTokenValid('delete-user-' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен.');
        }
        if ($user === $admin) {
            $this->addFlash('error', 'Нельзя удалить собственную учётную запись.');

            return $this->redirectToRoute('admin_user_index');
        }

        $this->users->remove($user);
        $this->addFlash('success', sprintf('Пользователь %s удалён.', $user->getEmail()));

        return $this->redirectToRoute('admin_user_index');
    }

    private function find(int $id): User
    {
        return $this->users->find($id) ?? throw $this->createNotFoundException('Пользователь не найден.');
    }
}
