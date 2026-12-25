<?php

/*
 * Что это: Unit-тест хранилища изображений (ЛР 9).
 * Что делает: Запись оригинала и миниатюры, безопасное имя, ошибка хранилища, ошибка БД без потерянных файлов,
 *   удаление.
 */

declare(strict_types=1);

namespace App\Tests\Unit\Media;

use App\Entity\Product;
use App\Media\ImageInspector;
use App\Media\InvalidImageException;
use App\Media\MediaStorage;
use App\Media\MediaStorageException;
use App\Media\ThumbnailGenerator;
use App\Tests\Support\ImageFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use PHPUnit\Framework\Attributes\Group;

/**
 * MediaStorage без БД: хранилище — настоящий Flysystem в памяти (или stub с ошибкой),
 * EntityManager — mock, чтобы проверить, вызывались ли persist() и flush().
 */
#[Group('uploads')]
final class MediaStorageTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        $this->files = new Filesystem(new InMemoryFilesystemAdapter());
    }

    public function testStoresOriginalAndThumbnail(): void
    {
        $path = ImageFactory::jpeg(1200, 800);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist');
        $em->expects($this->once())->method('flush');

        $media = $this->storage($this->files, $em)->store($this->upload($path, 'Доска задач.jpg'), $this->product(), null);

        self::assertMatchesRegularExpression('#^[0-9a-f]{2}/[0-9a-f]{32}\.jpg$#', $media->getStorageKey());
        self::assertSame('Доска задач.jpg', $media->getOriginalName());
        self::assertSame(hash_file('sha256', $path), $media->getChecksum());
        self::assertSame([1200, 800], [$media->getWidth(), $media->getHeight()]);
        self::assertSame(file_get_contents($path), $this->files->read($media->getOriginalPath()));
        self::assertSame([400, 267], array_slice(getimagesizefromstring($this->files->read($media->getThumbnailPath())), 0, 2));
    }

    public function testClientNameNeverBecomesPath(): void
    {
        $media = $this->storage($this->files, $this->createStub(EntityManagerInterface::class))
            ->store($this->upload(ImageFactory::jpeg(), '../../shell.jpg.php'), $this->product(), null);

        self::assertSame('shell.jpg.php', $media->getOriginalName()); // только для показа
        self::assertStringEndsWith('.jpg', $media->getStorageKey());   // расширение — по настоящему MIME
        self::assertStringNotContainsString('..', $media->getOriginalPath());
    }

    public function testSameFileTwiceGetsDifferentKeys(): void
    {
        $path = ImageFactory::png();
        $storage = $this->storage($this->files, $this->createStub(EntityManagerInterface::class));
        $a = $storage->store($this->upload($path, 'logo.png'), $this->product(), null);
        $b = $storage->store($this->upload($path, 'logo.png'), $this->product(), null);

        self::assertNotSame($a->getStorageKey(), $b->getStorageKey()); // второй файл не перезаписывает первый
        self::assertSame($a->getChecksum(), $b->getChecksum());
    }

    public function testFakeImageIsNotWritten(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');

        try {
            $this->storage($this->files, $em)->store($this->upload(ImageFactory::phpAsJpeg(), 'photo.jpg'), $this->product(), null);
            self::fail('Ожидалось InvalidImageException.');
        } catch (InvalidImageException) {
            self::assertSame([], $this->files->listContents('', true)->toArray());
        }
    }

    public function testStorageErrorDoesNotSaveMedia(): void
    {
        $failing = $this->createStub(FilesystemOperator::class);
        $failing->method('writeStream')->willThrowException(UnableToWriteFile::atLocation('original/x.jpg', 'диск заполнен'));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $em->expects($this->never())->method('flush');

        $this->expectException(MediaStorageException::class);
        $this->storage($failing, $em)->store($this->upload(ImageFactory::jpeg(), 'photo.jpg'), $this->product(), null);
    }

    public function testDatabaseErrorRemovesWrittenFiles(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('flush')->willThrowException(new \RuntimeException('БД недоступна'));

        try {
            $this->storage($this->files, $em)->store($this->upload(ImageFactory::jpeg(), 'photo.jpg'), $this->product(), null);
            self::fail('Ожидалось исключение БД.');
        } catch (\RuntimeException $e) {
            self::assertSame('БД недоступна', $e->getMessage());
            self::assertSame([], array_filter(
                $this->files->listContents('', true)->toArray(),
                static fn ($item) => $item->isFile(),
            )); // потерянных файлов нет
        }
    }

    public function testDeleteRemovesFiles(): void
    {
        $storage = $this->storage($this->files, $this->createStub(EntityManagerInterface::class));
        $media = $storage->store($this->upload(ImageFactory::jpeg(), 'photo.jpg'), $this->product(), null);

        $storage->delete($media);

        self::assertFalse($this->files->fileExists($media->getOriginalPath()));
        self::assertFalse($this->files->fileExists($media->getThumbnailPath()));
    }

    private function storage(FilesystemOperator $files, EntityManagerInterface $em): MediaStorage
    {
        return new MediaStorage($files, $em, new ImageInspector(), new ThumbnailGenerator(), new NullLogger());
    }

    private function upload(string $path, string $clientName): UploadedFile
    {
        return new UploadedFile($path, $clientName, null, null, true);
    }

    private function product(): Product
    {
        return new Product('Модуль «Диаграмма Ганта»', 'GA-005', 460_000, 700_000);
    }
}
