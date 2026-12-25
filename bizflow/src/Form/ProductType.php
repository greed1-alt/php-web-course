<?php

/*
 * Что это: Форма товара (ЛР 6).
 * Что делает: Поля названия, артикула, себестоимости, цены, активности, мест и периода оплаты.
 */

declare(strict_types=1);

namespace App\Form;

use App\Entity\BillingPeriod;
use App\Form\Model\ProductData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ProductType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $field = ['row_attr' => ['class' => 'field']];
        // divisor 100: в форме рубли, в модели копейки
        $money = $field + ['currency' => 'RUB', 'divisor' => 100];

        $builder
            ->add('name', TextType::class, $field + ['label' => 'Название'])
            ->add('sku', TextType::class, $field + ['label' => 'Артикул', 'attr' => ['placeholder' => 'AB-123']])
            ->add('costCents', MoneyType::class, $money + ['label' => 'Себестоимость'])
            ->add('priceCents', MoneyType::class, $money + ['label' => 'Цена'])
            ->add('seats', IntegerType::class, $field + [
                'label' => 'Мест в тарифе',
                'required' => false,
                'help' => 'Пусто — товар не зависит от числа мест (модуль, услуга).',
            ])
            ->add('billingPeriod', EnumType::class, $field + [
                'label' => 'Оплата',
                'class' => BillingPeriod::class,
                'choice_label' => static fn (BillingPeriod $period): string => $period->label(),
            ])
            ->add('active', CheckboxType::class, $field + ['label' => 'В продаже', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProductData::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'product_form',
        ]);
    }
}
