<?php

/*
 * Что это: Unit-тест миниатюр (ЛР 9).
 * Что делает: Размеры с сохранением пропорций, JPEG-миниатюра и прозрачность PNG.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Media;

use App\Media\ImageInspector;
use App\Media\ThumbnailGenerator;
use App\Tests\Support\ImageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('uploads')]
final class ThumbnailGeneratorTest extends TestCase
{
    /** @return iterable<string, array{int, int, int, int}> */
    public static function sizes(): iterable
    {
        yield 'альбомная 1200×800' => [1200, 800, 400, 267];
        yield 'книжная 500×2000' => [500, 2000, 100, 400];
        yield 'квадрат 6000×6000' => [6000, 6000, 400, 400];
        yield 'маленькая не увеличивается' => [300, 200, 300, 200];
    }

    #[DataProvider('sizes')]
    public function testFitKeepsProportions(int $w, int $h, int $tw, int $th): void
    {
        self::assertSame([$tw, $th], ThumbnailGenerator::fit($w, $h));
    }

    public function testJpegThumbnail(): void
    {
        $path = ImageFactory::jpeg(1200, 800);
        $data = (new ThumbnailGenerator())->create($path, (new ImageInspector())->inspect($path));
        $size = getimagesizefromstring($data);

        self::assertSame([400, 267], [$size[0], $size[1]]);
        self::assertSame('image/jpeg', $size['mime']);
    }

    public function testPngKeepsTransparency(): void
    {
        $path = ImageFactory::png(800, 800, transparent: true);
        $data = (new ThumbnailGenerator())->create($path, (new ImageInspector())->inspect($path));
        $thumb = imagecreatefromstring($data);

        self::assertSame(400, imagesx($thumb));
        self::assertSame(127, (imagecolorat($thumb, 0, 0) >> 24) & 0x7F); // угол полностью прозрачный
    }
}
