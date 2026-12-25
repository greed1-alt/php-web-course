<?php

/*
 * Что это: Форма строки заказа (ЛР 6).
 * Что делает: Выбор активного товара и количества.
 */

declare(strict_types=1);

namespace App\Form;

use App\Entity\Product;
use App\Form\Model\NewOrderLine;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class NewOrderLineType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('product', EntityType::class, [
                'class' => Product::class,
                'label' => 'Товар',
                'required' => false,
                'placeholder' => '— не выбран —',
                // Только товары в продаже: id снятого товара сервер отклонит как недопустимый выбор
                'query_builder' => static fn (ProductRepository $r) => $r->createQueryBuilder('p')
                    ->where('p.active = true')
                    ->orderBy('p.name', 'ASC'),
                'choice_label' => static fn (Product $p) => sprintf(
                    '%s (%s) — %s ₽',
                    $p->getName(),
                    $p->getSku(),
                    number_format($p->getPriceCents() / 100, 2, ',', ' '),
                ),
                'row_attr' => ['class' => 'field'],
            ])
            ->add('quantity', IntegerType::class, [
                'label' => 'Количество',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 100],
                'row_attr' => ['class' => 'field'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => NewOrderLine::class]);
    }
}
