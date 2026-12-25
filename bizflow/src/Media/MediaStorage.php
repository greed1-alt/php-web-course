<?php

/*
 * Что это: Сервис хранения изображений (ЛР 9).
 * Что делает: Проверяет файл, создаёт миниатюру, пишет файлы под случайным именем в Flysystem и запись Media в
 *   БД; при ошибке не оставляет «потерянных» файлов.
 */

declare(strict_types=1);

namespace App\Media;

use App\Entity\Media;
use App\Entity\Product;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Единственное место, которое работает с файлами изображений.
 * Хранилище — media.storage (Flysystem): локально var/storage/media, в тестах — память.
 *
 * Согласованность файла и записи в БД:
 * - файл не записался → записи Media нет;
 * - запись в БД не сохранилась → записанные файлы удаляются (не остаётся «потерянных» файлов);
 * - при удалении Media сначала удаляется запись, потом файлы.
 */
final readonly class MediaStorage
{
    public function __construct(
        private FilesystemOperator $storage,
        private EntityManagerInterface $em,
        private ImageInspector $inspector,
        private ThumbnailGenerator $thumbnails,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws InvalidImageException файл не прошёл проверку
     * @throws MediaStorageException хранилище не записало файл
     */
    public function store(UploadedFile $file, Product $product, ?User $uploadedBy): Media
    {
        if (!$file->isValid()) {
            throw new InvalidImageException('Файл не загружен: ' . $file->getErrorMessage());
        }

        $info = $this->inspector->inspect($file->getPathname());
        $thumbnail = $this->thumbnails->create($file->getPathname(), $info);

        $media = new Media(
            product: $product,
            storageKey: $this->newStorageKey($info),
            originalName: self::displayName($file->getClientOriginalName(), $info),
            mimeType: $info->mimeType,
            size: $info->size,
            checksum: $info->checksum,
            width: $info->width,
            height: $info->height,
            uploadedBy: $uploadedBy,
        );

        $written = [];
        try {
            $stream = fopen($file->getPathname(), 'rb');
            if ($stream === false) {
                throw new MediaStorageException('Не удалось открыть загруженный файл.');
            }
            try {
                $this->storage->writeStream($media->getOriginalPath(), $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
            $written[] = $media->getOriginalPath();
            $this->storage->write($media->getThumbnailPath(), $thumbnail);
            $written[] = $media->getThumbnailPath();
        } catch (FilesystemException $e) {
            $this->removeFiles($written);
            throw new MediaStorageException('Не удалось сохранить файл в хранилище.', 0, $e);
        }

        try {
            $this->em->persist($media);
            $this->em->flush();
        } catch (\Throwable $e) {
            $this->removeFiles($written); // запись не сохранилась — файлы не нужны
            throw $e;
        }

        return $media;
    }

    public function delete(Media $media): void
    {
        $paths = [$media->getOriginalPath(), $media->getThumbnailPath()];
        $this->em->remove($media);
        $this->em->flush();
        $this->removeFiles($paths);
    }

    /**
     * @return resource поток для StreamedResponse
     *
     * @throws MediaStorageException файла нет в хранилище
     */
    public function readStream(Media $media, bool $thumbnail = false)
    {
        try {
            return $this->storage->readStream($thumbnail ? $media->getThumbnailPath() : $media->getOriginalPath());
        } catch (FilesystemException $e) {
            throw new MediaStorageException('Файл не найден в хранилище.', 0, $e);
        }
    }

    /**
     * Случайное имя «a3/a3f1…e2.jpg»: из имени пользователя ничего не берётся,
     * поэтому нет ни «../», ни «.php», ни перезаписи чужого файла.
     */
    private function newStorageKey(ImageInfo $info): string
    {
        do {
            $hex = bin2hex(random_bytes(16));
            $key = substr($hex, 0, 2) . '/' . $hex . '.' . $info->extension();
        } while ($this->storage->fileExists('original/' . $key));

        return $key;
    }

    /** Имя для показа: только последняя часть пути, без управляющих символов, не длиннее 255. */
    public static function displayName(string $clientName, ImageInfo $info): string
    {
        $name = basename(str_replace('\\', '/', $clientName));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name));

        return mb_substr($name !== '' ? $name : 'image.' . $info->extension(), 0, 255);
    }

    /** @param list<string> $paths */
    private function removeFiles(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                $this->storage->delete($path);
            } catch (FilesystemException $e) {
                $this->logger->warning('Не удалось удалить файл из хранилища', ['path' => $path, 'exception' => $e]);
            }
        }
    }
}
