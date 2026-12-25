<?php

/*
 * Что это: Форма пользователя для администратора (ЛР 6).
 * Что делает: Имя, роли и блокировка пользователя.
 */

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Управление пользователем администратором: имя, роли, блокировка. */
final class UserAdminType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fullName', TextType::class, ['label' => 'Имя', 'row_attr' => ['class' => 'field']])
            ->add('roles', ChoiceType::class, [
                'label' => 'Роли (ROLE_USER есть у всех)',
                'choices' => [
                    'Продажи (ROLE_SALES)' => User::ROLE_SALES,
                    'Менеджер (ROLE_MANAGER)' => User::ROLE_MANAGER,
                    'Администратор (ROLE_ADMIN)' => User::ROLE_ADMIN,
                ],
                'multiple' => true,
                'expanded' => true,
                'row_attr' => ['class' => 'field field--wide'],
            ])
            ->add('active', CheckboxType::class, ['label' => 'Учётная запись активна', 'required' => false, 'row_attr' => ['class' => 'field']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'user_admin',
        ]);
    }
}
