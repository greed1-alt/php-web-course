<?php

/*
 * Что это: Форма клиента (ЛР 4).
 * Что делает: Описывает поля формы создания и редактирования клиента, их типы и подписи, CSRF-токен.
 */

declare(strict_types=1);

namespace App\Form;

use App\Entity\Customer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Описание формы клиента: какие поля, их типы и подписи. Правила проверки — в модели Customer. */
final class CustomerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $field = ['row_attr' => ['class' => 'field']]; // CSS-класс обёртки поля из frontend-basics.css

        $builder
            ->add('name', TextType::class, $field + [
                'label' => 'Имя',
                'attr' => ['maxlength' => Customer::NAME_MAX, 'autocomplete' => 'name'],
            ])
            ->add('email', EmailType::class, $field + [
                'label' => 'Email',
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add('phone', TelType::class, $field + [
                'label' => 'Телефон',
                'required' => false,
                'attr' => ['maxlength' => Customer::PHONE_MAX, 'autocomplete' => 'tel'],
            ])
            ->add('company', TextType::class, $field + [
                'label' => 'Компания',
                'required' => false,
                'attr' => ['maxlength' => Customer::COMPANY_MAX],
            ])
            ->add('comment', TextareaType::class, [
                'label' => sprintf('Комментарий (до %d символов)', Customer::COMMENT_MAX),
                'required' => false,
                'row_attr' => ['class' => 'field field--wide'],
                'attr' => ['maxlength' => Customer::COMMENT_MAX, 'rows' => 4],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Customer::class,
            // CSRF: в форму добавляется скрытое поле _token, сервер сверяет его с токеном в сессии
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'customer_form',
        ]);
    }
}
