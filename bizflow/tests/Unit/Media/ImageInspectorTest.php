<?php

/*
 * Что это: Unit-тест проверки изображений (ЛР 9).
 * Что делает: Настоящие JPEG, PNG, WebP проходят; PHP, HTML, SVG, GIF, пустой, большой и широкий файлы — нет.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Media;

use App\Media\ImageInspector;
use App\Media\InvalidImageException;
use App\Tests\Support\ImageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

/** Серверная проверка по содержимому файла, без Symfony и без хранилища. */
#[Group('uploads')]
#[Group('validation')]
final class ImageInspectorTest extends TestCase
{
    public function testValidJpeg(): void
    {
        $path = ImageFactory::jpeg(1200, 800);
        $info = (new ImageInspector())->inspect($path);

        self::assertSame('image/jpeg', $info->mimeType);
        self::assertSame([1200, 800], [$info->width, $info->height]);
        self::assertSame(filesize($path), $info->size);
        self::assertSame(hash_file('sha256', $path), $info->checksum);
        self::assertSame('jpg', $info->extension());
    }

    public function testValidPngAndWebp(): void
    {
        self::assertSame('png', (new ImageInspector())->inspect(ImageFactory::png())->extension());
        self::assertSame('webp', (new ImageInspector())->inspect(ImageFactory::webp())->extension());
    }

    /** @return iterable<string, array{string, string}> */
    public static function badFiles(): iterable
    {
        yield 'malware.php → photo.jpg' => [ImageFactory::phpAsJpeg(), 'Недопустимый тип'];
        yield 'HTML вместо JPEG' => [ImageFactory::htmlAsJpeg(), 'Недопустимый тип'];
        yield 'SVG с JavaScript' => [ImageFactory::svgWithScript(), 'Недопустимый тип'];
        yield 'GIF — неразрешённый MIME' => [ImageFactory::gif(), 'Недопустимый тип'];
        yield 'пустой файл' => [ImageFactory::empty(), 'Пустой файл'];
        yield 'больше 5 MB' => [ImageFactory::oversizedJpeg(), 'больше 5 MB'];
        yield 'ширина 6001' => [ImageFactory::png(6001, 10), 'больше 6000'];
    }

    #[DataProvider('badFiles')]
    public function testBadFileRejected(string $path, string $message): void
    {
        $this->expectException(InvalidImageException::class);
        $this->expectExceptionMessage($message);
        (new ImageInspector())->inspect($path);
    }
}
