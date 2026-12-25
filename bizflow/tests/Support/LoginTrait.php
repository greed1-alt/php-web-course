<?php

/*
 * Что это: Помощник входа в тестах (ЛР 6).
 * Что делает: Входит под тестовым пользователем из фикстур без отправки формы.
 */

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** Вход тестового пользователя из UserFixtures без отправки формы (KernelBrowser::loginUser). */
trait LoginTrait
{
    protected function logIn(KernelBrowser $client, string $email = 'sales@parsimony.test'): User
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertNotNull($user, "Нет тестового пользователя $email: загрузите фикстуры в тестовую БД.");
        $client->loginUser($user);

        return $user;
    }
}
