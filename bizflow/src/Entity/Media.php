<?php

/*
 * Что это: Сущность изображения товара (ЛР 9).
 * Что делает: Сведения о файле: случайный ключ в хранилище, исходное имя, MIME, размер, SHA-256, размеры,
 *   автор и товар.
 */

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MediaRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Изображение товара Parsimony: скриншот модуля, схема тарифа, логотип интеграции.
 * Сам файл лежит в хранилище media.storage (Flysystem), здесь — только сведения о нём.
 * Физическое имя — случайный storageKey; имя от пользователя хранится только для показа.
 */
#[ORM\Entity(repositoryClass: MediaRepository::class)]
#[ORM\Table(name: 'media')]
#[ORM\UniqueConstraint(name: 'uniq_media_storage_key', columns: ['storage_key'])]
#[ORM\Index(name: 'idx_media_checksum', columns: ['checksum'])]
class Media
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Например «a3/a3f19c…e2.jpg»: 32 случайных hex-символа и расширение по настоящему MIME. */
    #[ORM\Column(length: 100)]
    private string $storageKey;

    /** Имя от пользователя — только для подписи и Content-Disposition, на диск не попадает. */
    #[ORM\Column(length: 255)]
    private string $originalName;

    #[ORM\Column(length: 50)]
    private string $mimeType;

    /** Размер оригинала, байт. */
    #[ORM\Column]
    private int $size;

    /** SHA-256 содержимого, 64 hex-символа. */
    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column]
    private int $width;

    #[ORM\Column]
    private int $height;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Кто загрузил. Пользователя удалили — запись остаётся. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $uploadedBy;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;

    public function __construct(
        Product $product,
        string $storageKey,
        string $originalName,
        string $mimeType,
        int $size,
        string $checksum,
        int $width,
        int $height,
        ?User $uploadedBy = null,
    ) {
        $this->product = $product;
        $this->storageKey = $storageKey;
        $this->originalName = $originalName;
        $this->mimeType = $mimeType;
        $this->size = $size;
        $this->checksum = $checksum;
        $this->width = $width;
        $this->height = $height;
        $this->uploadedBy = $uploadedBy;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    /** Путь оригинала в хранилище. */
    public function getOriginalPath(): string
    {
        return 'original/' . $this->storageKey;
    }

    /** Путь миниатюры (не больше 400×400) в хранилище. */
    public function getThumbnailPath(): string
    {
        return 'thumb/' . $this->storageKey;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUploadedBy(): ?User
    {
        return $this->uploadedBy;
    }

    public function getProduct(): Product
    {
        return $this->product;
    }
}
