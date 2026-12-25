<?php

/*
 * Что это: Генератор миниатюр (ЛР 9).
 * Что делает: Уменьшает картинку до 400×400 с сохранением пропорций и прозрачности (GD).
 */

declare(strict_types=1);

namespace App\Media;

/**
 * Миниатюра не больше 400×400 с сохранением пропорций (GD).
 * Маленькие картинки не увеличиваются. Формат тот же, что у оригинала; прозрачность PNG/WebP сохраняется.
 */
final readonly class ThumbnailGenerator
{
    public const int MAX_SIDE = 400;

    /** Размер миниатюры для картинки $width×$height. @return array{int, int} */
    public static function fit(int $width, int $height, int $max = self::MAX_SIDE): array
    {
        $scale = min(1.0, $max / $width, $max / $height);

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }

    /** @return string содержимое файла миниатюры */
    public function create(string $sourcePath, ImageInfo $info): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($sourcePath));
        if ($source === false) {
            throw new InvalidImageException('Не удалось прочитать изображение для миниатюры.');
        }

        [$w, $h] = self::fit($info->width, $info->height);
        $thumb = imagecreatetruecolor($w, $h);
        if ($info->mimeType !== 'image/jpeg') {
            imagealphablending($thumb, false);
            imagesavealpha($thumb, true);
            imagefill($thumb, 0, 0, imagecolorallocatealpha($thumb, 0, 0, 0, 127));
        }
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $w, $h, $info->width, $info->height);

        ob_start();
        $ok = match ($info->mimeType) {
            'image/jpeg' => imagejpeg($thumb, null, 85),
            'image/png' => imagepng($thumb, null, 6),
            'image/webp' => imagewebp($thumb, null, 85),
        };
        $data = (string) ob_get_clean();

        if (!$ok || $data === '') {
            throw new InvalidImageException('Не удалось создать миниатюру.');
        }

        return $data;
    }
}
