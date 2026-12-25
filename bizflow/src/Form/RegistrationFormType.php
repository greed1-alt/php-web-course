<?php

/*
 * Что это: Форма регистрации (ЛР 6).
 * Что делает: Имя, email и пароль; поля ролей нет, поэтому назначить себе права нельзя.
 */

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Регистрация. Поля roles в форме нет: роль ROLE_USER выдаётся автоматически,
 * лишнее поле roles в запросе форма отклонит.
 */
final class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $field = ['row_attr' => ['class' => 'field']];

        $builder
            ->add('fullName', TextType::class, $field + ['label' => 'Имя и фамилия'])
            ->add('email', EmailType::class, $field + ['label' => 'Email', 'attr' => ['autocomplete' => 'email']])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false, // открытый пароль не попадает в сущность, сохраняется только hash
                'invalid_message' => 'Пароли не совпадают.',
                'first_options' => $field + ['label' => 'Пароль', 'attr' => ['autocomplete' => 'new-password']],
                'second_options' => $field + ['label' => 'Пароль ещё раз', 'attr' => ['autocomplete' => 'new-password']],
                'constraints' => [
                    new Assert\NotBlank(message: 'Введите пароль.'),
                    new Assert\Length(min: 8, max: 4096, minMessage: 'Пароль не короче {{ limit }} символов.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'registration',
        ]);
    }
}
