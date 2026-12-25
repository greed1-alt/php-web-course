<?php

/*
 * Что это: Форма загрузки изображения (ЛР 9).
 * Что делает: Поле файла с проверкой: JPEG, PNG или WebP, до 5 MB и до 6000×6000.
 */

declare(strict_types=1);

namespace App\Form;

use App\Media\ImageInspector;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Форма загрузки изображения товара. Validator проверяет файл первым (понятные сообщения у поля),
 * MediaStorage → ImageInspector проверяет его ещё раз перед сохранением.
 */
final class MediaUploadType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('file', FileType::class, [
            'label' => 'Изображение (JPEG, PNG или WebP, до 5 MB, до 6000×6000)',
            'row_attr' => ['class' => 'field'],
            'attr' => ['accept' => implode(',', array_keys(ImageInspector::ALLOWED))],
            'constraints' => [
                new Assert\NotNull(message: 'Выберите файл.'),
                new Assert\Image(
                    maxSize: ImageInspector::MAX_BYTES,
                    mimeTypes: array_keys(ImageInspector::ALLOWED),
                    maxWidth: ImageInspector::MAX_SIDE,
                    maxHeight: ImageInspector::MAX_SIDE,
                    detectCorrupted: true,
                    maxSizeMessage: 'Файл больше 5 MB.',
                    uploadIniSizeErrorMessage: 'Файл больше {{ limit }} {{ suffix }}: так ограничено в php.ini (upload_max_filesize).',
                    mimeTypesMessage: 'Недопустимый тип файла ({{ type }}). Разрешены JPEG, PNG и WebP.',
                    maxWidthMessage: 'Ширина больше {{ max_width }} пикселей.',
                    maxHeightMessage: 'Высота больше {{ max_height }} пикселей.',
                    corruptedMessage: 'Файл повреждён или не является изображением.',
                    disallowEmptyMessage: 'Пустой файл.',
                ),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'media_upload',
        ]);
    }
}
