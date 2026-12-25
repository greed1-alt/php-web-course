<?php

/*
 * Что это: Тест формы клиента (ЛР 4).
 * Что делает: Создание, ошибки проверки полей, неверный CSRF-токен, лишние поля и защита от XSS.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Group;

/** Форма CustomerType теперь сохраняет клиента в БД через Doctrine. Изменения откатываются после теста. */
#[Group('validation')]
#[Group('crud')]
final class CustomerFormTest extends WebTestCase
{
    use LoginTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->logIn($this->client);
    }

    public function testFormOpens(): void
    {
        $this->client->request('GET', '/customers/new');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="customer[_token]"]');
        self::assertSelectorExists('textarea[maxlength="1000"]');
    }

    public function testSuccessfulCreateSavesToDatabase(): void
    {
        $before = $this->count();
        $this->submit(['customer[name]' => 'Глеб Ярош', 'customer[email]' => 'gleb@example.com']);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Клиент «Глеб Ярош» создан.');
        self::assertSame($before + 1, $this->count());
        self::assertNotNull($this->repo()->findOneBy(['email' => 'gleb@example.com']));
    }

    public function testDuplicateEmailRejected(): void
    {
        $before = $this->count();
        $this->submit(['customer[email]' => 'ivan@example.com']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Клиент с таким email уже существует.');
        self::assertSame($before, $this->count());
    }

    public function testEmptyName(): void
    {
        $this->submit(['customer[name]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Укажите имя клиента.');
    }

    public function testInvalidEmail(): void
    {
        $this->submit(['customer[email]' => 'not-an-email']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Некорректный email.');
    }

    public function testTooLongComment(): void
    {
        $this->submit(['customer[comment]' => str_repeat('а', Customer::COMMENT_MAX + 1)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Комментарий не длиннее 1000 символов.');
    }

    public function testInvalidCsrfToken(): void
    {
        $before = $this->count();
        $this->submit(['customer[_token]' => 'fake-token']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, $this->count());
    }

    public function testScriptIsEscapedNotExecuted(): void
    {
        $this->submit(['customer[name]' => '<script>alert(1)</script>']);
        self::assertResponseRedirects();
        $this->client->followRedirect();

        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testEdit(): void
    {
        $id = $this->repo()->findOneBy(['email' => 'ivan@example.com'])->getId();
        $crawler = $this->client->request('GET', "/customers/$id/edit");
        self::assertInputValueSame('customer[name]', 'Иван Иванов');

        $this->client->submit($crawler->selectButton('Сохранить')->form(['customer[name]' => 'Иван Алексеев']));

        self::assertResponseRedirects("/customers/$id");
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Иван Алексеев');
    }

    /** @param array<string, string> $override */
    private function submit(array $override): void
    {
        $crawler = $this->client->request('GET', '/customers/new');
        $form = $crawler->selectButton('Сохранить')->form([
            'customer[name]' => 'Тест Тестов',
            'customer[email]' => 'test' . bin2hex(random_bytes(3)) . '@example.com',
        ]);
        foreach ($override as $field => $value) {
            $form[$field] = $value;
        }
        $this->client->submit($form);
    }

    private function repo(): CustomerRepository
    {
        return static::getContainer()->get(CustomerRepository::class);
    }

    private function count(): int
    {
        return $this->repo()->count([]);
    }
}
