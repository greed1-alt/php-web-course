<?php

/*
 * Что это: Функциональный тест загрузки изображений (ЛР 9).
 * Что делает: Загрузка JPEG и PNG, отклонение плохих файлов, опасные имена, показ, удаление, CSRF и права
 *   доступа.
 */

declare(strict_types=1);

namespace App\Tests\Media;

use App\Entity\Media;
use App\Entity\Product;
use App\Media\MediaStorage;
use App\Media\MediaStorageException;
use App\Repository\MediaRepository;
use App\Repository\ProductRepository;
use App\Repository\UserRepository;
use App\Tests\Support\ImageFactory;
use App\Tests\Support\LoginTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use PHPUnit\Framework\Attributes\Group;

/**
 * Загрузка, показ и удаление изображений через HTTP. В окружении test хранилище media.storage — в памяти
 * (config/packages/flysystem.yaml), поэтому ядро между запросами не перезапускается (disableReboot):
 * иначе файлы, записанные первым запросом, пропали бы.
 */
#[Group('uploads')]
#[Group('authorization')]
final class MediaUploadTest extends WebTestCase
{
    use LoginTrait;

    public function testManagerUploadsJpeg(): void
    {
        $client = $this->client('manager@parsimony.test');
        $path = ImageFactory::jpeg(1200, 800);

        $this->upload($client, $path, 'Диаграмма Ганта.jpg');

        self::assertResponseRedirects('/products/' . $this->product()->getId());
        $media = $this->lastMedia();
        self::assertSame('image/jpeg', $media->getMimeType());
        self::assertSame('Диаграмма Ганта.jpg', $media->getOriginalName());
        self::assertSame([1200, 800], [$media->getWidth(), $media->getHeight()]);
        self::assertSame(hash_file('sha256', $path), $media->getChecksum());
        self::assertSame('manager@parsimony.test', $media->getUploadedBy()?->getUserIdentifier());
        self::assertTrue($this->stored($media));
        self::assertTrue($this->stored($media, thumbnail: true));

        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'загружено');
        self::assertSelectorExists('#media-' . $media->getId() . ' img');
    }

    public function testManagerUploadsPng(): void
    {
        $client = $this->client('manager@parsimony.test');
        $this->upload($client, ImageFactory::png(), 'logo.png');

        self::assertResponseRedirects();
        self::assertStringEndsWith('.png', $this->lastMedia()->getStorageKey());
    }

    /** @return iterable<string, array{string, string, string}> файл, имя от клиента, ожидаемое сообщение */
    public static function rejectedFiles(): iterable
    {
        yield 'файл > 5 MB' => [ImageFactory::oversizedJpeg(), 'big.jpg', 'Файл больше'];
        yield 'неизвестный MIME (GIF)' => [ImageFactory::gif(), 'anim.gif', 'Недопустимый тип файла'];
        yield 'malware.php → photo.jpg' => [ImageFactory::phpAsJpeg(), 'photo.jpg', 'Недопустимый тип файла'];
        yield 'HTML вместо JPEG' => [ImageFactory::htmlAsJpeg(), 'photo.jpg', 'Недопустимый тип файла'];
        yield 'SVG с JavaScript' => [ImageFactory::svgWithScript(), 'logo.svg', 'Недопустимый тип файла'];
        yield 'пустой файл' => [ImageFactory::empty(), 'empty.jpg', 'Пустой файл.'];
        yield 'ширина больше 6000' => [ImageFactory::png(6001, 10), 'wide.png', 'Ширина больше 6000'];
    }

    #[DataProvider('rejectedFiles')]
    public function testRejectedFile(string $path, string $clientName, string $message): void
    {
        $client = $this->client('manager@parsimony.test');
        $before = $this->mediaCount();

        $this->upload($client, $path, $clientName);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#upload-form', $message);
        self::assertSame($before, $this->mediaCount());
    }

    /** shell.php.jpg и shell.jpg.php с содержимым JPEG: принимаются как картинка, на диске — случайное имя .jpg */
    public function testDoubleExtensionAndPathTraversalNames(): void
    {
        $client = $this->client('manager@parsimony.test');

        foreach (['shell.php.jpg', 'shell.jpg.php', '../../x.jpg'] as $name) {
            $this->upload($client, ImageFactory::jpeg(300, 200), $name);
            self::assertResponseRedirects();
            $media = $this->lastMedia();
            self::assertMatchesRegularExpression('#^[0-9a-f]{2}/[0-9a-f]{32}\.jpg$#', $media->getStorageKey());
            self::assertStringNotContainsString('/', $media->getOriginalName());
        }
    }

    public function testShowServesImageWithSafeHeaders(): void
    {
        $client = $this->client('sales@parsimony.test');
        $media = $this->storedMedia('manager@parsimony.test');

        $client->request('GET', '/media/' . $media->getId());
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');

        $client->request('GET', '/media/' . $media->getId() . '?variant=thumb');
        self::assertResponseIsSuccessful();
    }

    public function testManagerDeletesOwnMedia(): void
    {
        $client = $this->client('manager@parsimony.test');
        $media = $this->storedMedia('manager@parsimony.test');
        $id = $media->getId();

        $client->request('DELETE', '/media/' . $id, server: ['HTTP_X_CSRF_TOKEN' => $this->deleteToken($client, $media)]);

        self::assertResponseStatusCodeSame(204);
        self::assertNull(static::getContainer()->get(MediaRepository::class)->find($id));
        self::assertFalse($this->stored($media));                   // физический файл удалён
        self::assertFalse($this->stored($media, thumbnail: true));
    }

    public function testDeleteWithoutCsrfTokenRejected(): void
    {
        $client = $this->client('manager@parsimony.test');
        $media = $this->storedMedia('manager@parsimony.test');

        $client->request('DELETE', '/media/' . $media->getId(), server: ['HTTP_X_CSRF_TOKEN' => 'fake']);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(static::getContainer()->get(MediaRepository::class)->find($media->getId()));
    }

    public function testMissingMedia(): void
    {
        $client = $this->client('manager@parsimony.test');

        $client->request('GET', '/media/999999');
        self::assertResponseStatusCodeSame(404);
        $client->request('DELETE', '/media/999999', server: ['HTTP_X_CSRF_TOKEN' => 'x']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testSalesCannotUpload(): void
    {
        $client = $this->client('sales@parsimony.test');
        $client->request('POST', '/products/' . $this->product()->getId() . '/media', [], [
            'media_upload' => ['file' => new UploadedFile(ImageFactory::jpeg(), 'photo.jpg', null, null, true)],
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testRoleUserCannotViewMedia(): void
    {
        $client = $this->client('user@parsimony.test');
        $client->request('GET', '/media/' . $this->storedMedia('manager@parsimony.test')->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testManagerCannotDeleteSomeoneElsesMedia(): void
    {
        $client = $this->client('manager@parsimony.test');
        $media = $this->storedMedia('admin@parsimony.test'); // загрузил администратор

        $client->request('DELETE', '/media/' . $media->getId(), server: ['HTTP_X_CSRF_TOKEN' => 'any']);

        self::assertResponseStatusCodeSame(403); // права проверяются раньше CSRF
        self::assertTrue($this->stored($media));
    }

    public function testSalesCannotDelete(): void
    {
        $client = $this->client('sales@parsimony.test');
        $media = $this->storedMedia('manager@parsimony.test');

        $client->request('DELETE', '/media/' . $media->getId(), server: ['HTTP_X_CSRF_TOKEN' => 'any']);

        self::assertResponseStatusCodeSame(403);
    }

    private function client(string $email): KernelBrowser
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->logIn($client, $email);

        return $client;
    }

    private function upload(KernelBrowser $client, string $path, string $clientName): void
    {
        $url = '/products/' . $this->product()->getId();
        $crawler = $client->request('GET', $url);
        $token = $crawler->filter('input[name="media_upload[_token]"]')->attr('value');

        $client->request('POST', $url . '/media', ['media_upload' => ['_token' => $token]], [
            'media_upload' => ['file' => new UploadedFile($path, $clientName, null, null, true)],
        ]);
    }

    /** Изображение, загруженное пользователем $email напрямую через сервис (в той же памяти, что у клиента). */
    private function storedMedia(string $email): Media
    {
        $container = static::getContainer();
        $user = $container->get(UserRepository::class)->findOneBy(['email' => $email]);

        return $container->get(MediaStorage::class)->store(new UploadedFile(ImageFactory::jpeg(), 'screen.jpg', null, null, true), $this->product(), $user);
    }

    private function deleteToken(KernelBrowser $client, Media $media): string
    {
        $crawler = $client->request('GET', '/products/' . $media->getProduct()->getId());

        return (string) $crawler->filter('[data-target="media-' . $media->getId() . '"]')->attr('data-csrf');
    }

    private function product(): Product
    {
        return static::getContainer()->get(ProductRepository::class)->findOneBy(['sku' => 'GA-005']);
    }

    private function lastMedia(): Media
    {
        return static::getContainer()->get(MediaRepository::class)->findOneBy([], ['id' => 'DESC']);
    }

    private function mediaCount(): int
    {
        return static::getContainer()->get(MediaRepository::class)->count([]);
    }

    /** Есть ли файл в хранилище (в тестах — в памяти). */
    private function stored(Media $media, bool $thumbnail = false): bool
    {
        try {
            fclose(static::getContainer()->get(MediaStorage::class)->readStream($media, $thumbnail));

            return true;
        } catch (MediaStorageException) {
            return false;
        }
    }
}
