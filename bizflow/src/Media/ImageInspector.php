<?php

/*
 * Что это: Проверка изображения на сервере (ЛР 9).
 * Что делает: Определяет тип по содержимому файла, размеры и SHA-256; отклоняет не картинки, большие и пустые
 *   файлы.
 */

declare(strict_types=1);

namespace App\Media;

/**
 * Серверная проверка изображения по содержимому файла:
 * MIME — через fileinfo (сигнатура файла), габариты — через getimagesize(), SHA-256 — hash_file().
 * Файл malware.php, переименованный в photo.jpg, определится как text/x-php и будет отклонён.
 */
final readonly class ImageInspector
{
    /** Разрешённые MIME => расширение для хранилища. */
    public const array ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public const int MAX_BYTES = 5_000_000;
    public const int MAX_SIDE = 6000;

    public function inspect(string $path): ImageInfo
    {
        $size = @filesize($path);
        if ($size === false || $size === 0) {
            throw new InvalidImageException('Пустой файл.');
        }
        if ($size > self::MAX_BYTES) {
            throw new InvalidImageException('Файл больше 5 MB.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!is_string($mime) || !isset(self::ALLOWED[$mime])) {
            throw new InvalidImageException(sprintf('Недопустимый тип файла (%s). Разрешены JPEG, PNG и WebP.', is_string($mime) ? $mime : 'не определён'));
        }

        $image = @getimagesize($path);
        if ($image === false || ($image['mime'] ?? null) !== $mime) {
            throw new InvalidImageException('Файл повреждён или не является изображением.');
        }
        [$width, $height] = $image;
        if ($width < 1 || $height < 1) {
            throw new InvalidImageException('Файл повреждён или не является изображением.');
        }
        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE) {
            throw new InvalidImageException(sprintf('Размеры изображения больше %d пикселей по одной из сторон.', self::MAX_SIDE));
        }

        return new ImageInfo($mime, $size, $width, $height, (string) hash_file('sha256', $path));
    }
}
