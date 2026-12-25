<?php

/*
 * Что это: Тесты аутентификации (ЛР 6).
 * Что делает: Регистрация, вход, выход, блокировка пользователя и данные в сессии.
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\UserFixtures;
use App\Repository\UserRepository;
use App\Tests\Support\LoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use PHPUnit\Framework\Attributes\Group;

/** Регистрация, вход, выход, профиль и данные в сессии. */
#[Group('authentication')]
final class AuthenticationTest extends WebTestCase
{
    use LoginTrait;

    public function testLoginWithValidCredentials(): void
    {
        $client = static::createClient();
        $this->submitLogin($client, 'sales@parsimony.test', UserFixtures::PASSWORD);

        self::assertResponseRedirects('/profile');
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Семён Продажин');
    }

    public function testLoginWithWrongPassword(): void
    {
        $client = static::createClient();
        $this->submitLogin($client, 'sales@parsimony.test', 'wrong-password');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorExists('.flash--error');
        $client->request('GET', '/profile');
        self::assertResponseRedirects('/login'); // не вошёл
    }

    public function testBlockedUserCannotLogIn(): void
    {
        $client = static::createClient();
        $this->submitLogin($client, 'blocked@parsimony.test', UserFixtures::PASSWORD);
        $client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'Учётная запись отключена');
    }

    public function testSessionDoesNotContainPassword(): void
    {
        $client = static::createClient();
        $this->submitLogin($client, 'sales@parsimony.test', UserFixtures::PASSWORD);
        $client->followRedirect();

        $hash = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'sales@parsimony.test'])->getPassword();
        $token = (string) $client->getRequest()->getSession()->get('_security_main');

        self::assertNotSame('', $token);
        self::assertStringNotContainsString($hash, $token);
        self::assertStringNotContainsString(UserFixtures::PASSWORD, $token);
    }

    public function testLogout(): void
    {
        $client = static::createClient();
        $this->submitLogin($client, 'sales@parsimony.test', UserFixtures::PASSWORD);
        $crawler = $client->followRedirect();

        $client->submit($crawler->filter('.user-bar form')->form());
        self::assertResponseRedirects('/');

        $client->request('GET', '/profile');
        self::assertResponseRedirects('/login');
    }

    public function testRegistrationStoresHashAndGivesOnlyRoleUser(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/register');
        $client->submit($crawler->selectButton('Зарегистрироваться')->form([
            'registration_form[fullName]' => 'Глеб Ярош',
            'registration_form[email]' => 'gleb@parsimony.test',
            'registration_form[plainPassword][first]' => 'Very-Secret-2026',
            'registration_form[plainPassword][second]' => 'Very-Secret-2026',
        ]));

        self::assertResponseRedirects('/login');
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'gleb@parsimony.test']);
        self::assertNotNull($user);
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertNotSame('Very-Secret-2026', $user->getPassword());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'Very-Secret-2026'));

        // и сразу может войти
        $this->submitLogin($client, 'gleb@parsimony.test', 'Very-Secret-2026');
        self::assertResponseRedirects('/profile');
    }

    public function testRegistrationCannotSetRoles(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/register');
        $token = $crawler->filter('input[name="registration_form[_token]"]')->attr('value');

        $client->request('POST', '/register', ['registration_form' => [
            'fullName' => 'Хакер',
            'email' => 'hacker@parsimony.test',
            'plainPassword' => ['first' => 'Very-Secret-2026', 'second' => 'Very-Secret-2026'],
            'roles' => ['ROLE_ADMIN'], // лишнее поле
            '_token' => $token,
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'hacker@parsimony.test']));
    }

    public function testRegistrationValidation(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/register');
        $client->submit($crawler->selectButton('Зарегистрироваться')->form([
            'registration_form[fullName]' => 'Дубль',
            'registration_form[email]' => 'sales@parsimony.test', // занят
            'registration_form[plainPassword][first]' => 'short',
            'registration_form[plainPassword][second]' => 'short',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Пользователь с таким email уже зарегистрирован.');
        self::assertSelectorTextContains('form', 'Пароль не короче 8 символов.');
    }

    public function testProfileForRoleUser(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'user@parsimony.test');
        $client->request('GET', '/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'user@parsimony.test');
        self::assertSelectorTextContains('table', 'ROLE_USER');
    }

    public function testDashboardPeriodIsRememberedInSession(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');

        $client->request('GET', '/dashboard?period=30');
        $client->request('GET', '/dashboard'); // без параметра

        self::assertSelectorTextContains('.period [aria-current="page"]', '30 дней');
        self::assertSame('30', $client->getRequest()->getSession()->get('dashboard_period'));

        $client->request('GET', '/dashboard?period=999');
        self::assertResponseStatusCodeSame(400);
    }

    public function testOrderFilterIsRememberedInSession(): void
    {
        $client = static::createClient();
        $this->logIn($client, 'sales@parsimony.test');

        $client->request('GET', '/orders?status=cancelled');
        $client->request('GET', '/orders');
        self::assertSame('cancelled', $client->getRequest()->getSession()->get('orders_status'));

        $client->request('GET', '/profile');
        self::assertSelectorTextContains('body', 'cancelled');

        $client->request('GET', '/orders?status=all');
        self::assertNull($client->getRequest()->getSession()->get('orders_status'));
    }

    private function submitLogin(KernelBrowser $client, string $email, string $password): void
    {
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Войти')->form(['_username' => $email, '_password' => $password]));
    }
}
