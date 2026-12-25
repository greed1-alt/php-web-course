<?php

/*
 * Что это: Сущность пользователя (таблица app_user, ЛР 6).
 * Что делает: Email, имя, роли, hash пароля, активность; в сессию попадает без hash пароля.
 */

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** Пользователь системы. Таблица app_user: слово USER зарезервировано в ряде СУБД. */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[ORM\UniqueConstraint(name: 'uniq_user_email', columns: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'Пользователь с таким email уже зарегистрирован.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const string ROLE_USER = 'ROLE_USER';
    public const string ROLE_SALES = 'ROLE_SALES';
    public const string ROLE_MANAGER = 'ROLE_MANAGER';
    public const string ROLE_ADMIN = 'ROLE_ADMIN';

    /** Роли, которые можно назначить. ROLE_USER есть у всех автоматически. */
    public const array ASSIGNABLE_ROLES = [self::ROLE_SALES, self::ROLE_MANAGER, self::ROLE_ADMIN];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Укажите email.')]
    #[Assert\Email(message: 'Некорректный email.')]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    /** Только hash пароля (bcrypt/argon2), открытый пароль нигде не хранится. */
    #[ORM\Column]
    private ?string $password = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Укажите имя.')]
    #[Assert\Length(min: 2, max: 100, minMessage: 'Имя не короче {{ limit }} символов.', maxMessage: 'Имя не длиннее {{ limit }} символов.')]
    private ?string $fullName = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email !== null ? mb_strtolower(trim($email)) : null;

        return $this;
    }

    /** Идентификатор для входа — email. */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = self::ROLE_USER;

        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles неизвестные роли отбрасываются */
    public function setRoles(array $roles): static
    {
        $this->roles = array_values(array_intersect(self::ASSIGNABLE_ROLES, $roles));

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    /** Принимает уже захешированный пароль. */
    public function setPassword(string $hashedPassword): static
    {
        $this->password = $hashedPassword;

        return $this;
    }

    public function getFullName(): ?string
    {
        return $this->fullName;
    }

    public function setFullName(?string $fullName): static
    {
        $this->fullName = $fullName;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Что попадает в сессию. Вместо hash пароля сохраняется только его контрольная сумма crc32c:
     * по ней Symfony замечает смену пароля и завершает старые сессии, а сам hash из сессии не утечёт.
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0" . self::class . "\0password"] = hash('crc32c', (string) $this->password);

        return $data;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // Открытый пароль в сущности не хранится, стирать нечего (метод удаляется в Symfony 8).
    }
}
