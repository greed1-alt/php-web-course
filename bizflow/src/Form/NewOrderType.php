<?php

/*
 * Что это: Форма нового заказа (ЛР 6).
 * Что делает: Выбор клиента и несколько строк с товарами.
 */

declare(strict_types=1);

namespace App\Form;

use App\Entity\Customer;
use App\Form\Model\NewOrderData;
use App\Repository\CustomerRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class NewOrderType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('customer', EntityType::class, [
                'class' => Customer::class,
                'label' => 'Клиент',
                'placeholder' => '— выберите клиента —',
                'choice_label' => 'name',
                'query_builder' => static fn (CustomerRepository $r) => $r->createQueryBuilder('c')->orderBy('c.name', 'ASC'),
                'row_attr' => ['class' => 'field field--wide'],
            ])
            ->add('lines', CollectionType::class, [
                'entry_type' => NewOrderLineType::class,
                'label' => 'Позиции',
                'row_attr' => ['class' => 'field field--wide order-lines'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => NewOrderData::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'new_order',
        ]);
    }
}
