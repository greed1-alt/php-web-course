<?php

/*
 * Что это: Генератор файлов для тестов загрузки (ЛР 9).
 * Что делает: Создаёт настоящие JPEG, PNG, WebP и подделки: PHP и HTML под видом .jpg, SVG со скриптом, пустой
 *   и слишком большой файл.
 */

declare(strict_types=1);

namespace App\Tests\Support;

/** Временные файлы для тестов загрузки: настоящие картинки (GD) и подделки. Удаляются в конце процесса. */
final class ImageFactory
{
    /** @var list<string> */
    private static array $files = [];

    public static function jpeg(int $width = 1200, int $height = 800): string
    {
        return self::fromGd($width, $height, static fn (\GdImage $im, string $path) => imagejpeg($im, $path, 90), '.jpg');
    }

    public static function png(int $width = 640, int $height = 480, bool $transparent = false): string
    {
        return self::fromGd($width, $height, static function (\GdImage $im, string $path) use ($transparent): bool {
            if ($transparent) {
                imagealphablending($im, false);
                imagesavealpha($im, true);
                imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
            }

            return imagepng($im, $path);
        }, '.png');
    }

    public static function webp(int $width = 800, int $height = 600): string
    {
        return self::fromGd($width, $height, static fn (\GdImage $im, string $path) => imagewebp($im, $path, 80), '.webp');
    }

    public static function gif(): string
    {
        return self::fromGd(100, 100, static fn (\GdImage $im, string $path) => imagegif($im, $path), '.gif');
    }

    /** Настоящий JPEG, дополненный нулями до размера больше 5 MB. */
    public static function oversizedJpeg(): string
    {
        $path = self::jpeg(200, 200);
        file_put_contents($path, str_repeat("\0", 5_000_001), FILE_APPEND);

        return $path;
    }

    /** malware.php, переименованный в photo.jpg. */
    public static function phpAsJpeg(): string
    {
        return self::text("<?php system(\$_GET['cmd'] ?? 'id');\n", '.jpg');
    }

    public static function svgWithScript(): string
    {
        return self::text('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>', '.svg');
    }

    public static function htmlAsJpeg(): string
    {
        return self::text("<!doctype html><html><body><script>alert(1)</script></body></html>\n", '.jpg');
    }

    public static function empty(): string
    {
        return self::text('', '.jpg');
    }

    private static function fromGd(int $width, int $height, callable $save, string $suffix): string
    {
        $im = imagecreatetruecolor($width, $height);
        imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, imagecolorallocate($im, 23, 78, 166));
        imagefilledellipse($im, intdiv($width, 2), intdiv($height, 2), intdiv($width, 2), intdiv($height, 2), imagecolorallocate($im, 138, 180, 248));
        $path = self::tempPath($suffix);
        $save($im, $path);

        return $path;
    }

    private static function text(string $content, string $suffix): string
    {
        $path = self::tempPath($suffix);
        file_put_contents($path, $content);

        return $path;
    }

    private static function tempPath(string $suffix): string
    {
        $path = sys_get_temp_dir() . '/parsimony-test-' . bin2hex(random_bytes(6)) . $suffix;
        if (self::$files === []) {
            register_shutdown_function(static function (): void {
                foreach (self::$files as $file) {
                    @unlink($file);
                }
            });
        }
        self::$files[] = $path;

        return $path;
    }
}
