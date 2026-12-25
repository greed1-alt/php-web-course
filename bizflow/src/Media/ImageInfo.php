<?php

/*
 * Что это: Сведения об изображении (ЛР 9).
 * Что делает: Настоящий MIME, размер, ширина, высота и SHA-256, определённые сервером.
 */

declare(strict_types=1);

namespace App\Media;

/** Что сервер сам узнал о файле — без доверия к имени, расширению и Content-Type от браузера. */
final readonly class ImageInfo
{
    public function __construct(
        public string $mimeType,
        public int $size,
        public int $width,
        public int $height,
        public string $checksum,
    ) {
    }

    /** Расширение для физического имени — по настоящему MIME, а не по имени файла. */
    public function extension(): string
    {
        return ImageInspector::ALLOWED[$this->mimeType];
    }
}
