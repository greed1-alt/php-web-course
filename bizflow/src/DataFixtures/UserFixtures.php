<?php

/*
 * Что это: Тестовые пользователи (ЛР 6).
 * Что делает: Создаёт пользователей всех ролей и заблокированного с общим учебным паролем.
 */

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Тестовые пользователи всех ролей. Пароль один для всех и только для учебной/тестовой базы:
 * в БД он хранится в виде hash.
 */
final class UserFixtures extends Fixture
{
    public const string PASSWORD = 'Parsimony-2026';

    /** @var array<string, array{string, list<string>, bool}> email => [имя, роли, активен] */
    public const array USERS = [
        'user@parsimony.test' => ['Ульяна Пользователь', [], true],
        'sales@parsimony.test' => ['Семён Продажин', [User::ROLE_SALES], true],
        'manager@parsimony.test' => ['Марина Менеджерова', [User::ROLE_MANAGER], true],
        'admin@parsimony.test' => ['Антон Админов', [User::ROLE_ADMIN], true],
        'blocked@parsimony.test' => ['Борис Заблокированный', [User::ROLE_SALES], false],
    ];

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        foreach (self::USERS as $email => [$name, $roles, $active]) {
            $user = (new User())
                ->setEmail($email)
                ->setFullName($name)
                ->setRoles($roles)
                ->setActive($active);
            $user->setPassword($this->hasher->hashPassword($user, self::PASSWORD));
            $manager->persist($user);
            $this->addReference('user:' . $email, $user);
        }
        $manager->flush();
    }
}
