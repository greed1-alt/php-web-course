<?php

/*
 * Что это: Сущность клиента-организации (таблица customer).
 * Что делает: Имя, email, телефон, компания, комментарий и связь с заказами; правила проверки полей.
 */

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CustomerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CustomerRepository::class)]
#[ORM\Table(name: 'customer')]
#[ORM\UniqueConstraint(name: 'uniq_customer_email', columns: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'Клиент с таким email уже существует.')]
class Customer
{
    public const int NAME_MAX = 100;
    public const int PHONE_MAX = 20;
    public const int COMPANY_MAX = 150;
    public const int COMMENT_MAX = 1000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['customer:read', 'order:read'])]
    private ?int $id = null;

    #[ORM\Column(length: self::NAME_MAX)]
    #[Assert\NotBlank(message: 'Укажите имя клиента.')]
    #[Assert\Length(min: 2, max: self::NAME_MAX, minMessage: 'Имя не короче {{ limit }} символов.', maxMessage: 'Имя не длиннее {{ limit }} символов.')]
    #[Groups(['customer:read', 'order:read'])]
    private ?string $name = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Укажите email.')]
    #[Assert\Email(message: 'Некорректный email.')]
    #[Assert\Length(max: 180)]
    #[Groups(['customer:read'])]
    private ?string $email = null;

    #[ORM\Column(length: self::PHONE_MAX, nullable: true)]
    #[Assert\Length(max: self::PHONE_MAX, maxMessage: 'Телефон не длиннее {{ limit }} символов.')]
    #[Groups(['customer:read'])]
    private ?string $phone = null;

    #[ORM\Column(length: self::COMPANY_MAX, nullable: true)]
    #[Assert\Length(max: self::COMPANY_MAX, maxMessage: 'Название компании не длиннее {{ limit }} символов.')]
    #[Groups(['customer:read', 'order:read'])]
    private ?string $company = null;

    #[ORM\Column(length: self::COMMENT_MAX, nullable: true)]
    #[Assert\Length(max: self::COMMENT_MAX, maxMessage: 'Комментарий не длиннее {{ limit }} символов.')]
    #[Groups(['customer:read'])]
    private ?string $comment = null;

    #[ORM\Column]
    #[Groups(['customer:read'])]
    private \DateTimeImmutable $createdAt;

    /**
     * Обратная (inverse) сторона связи 1:N. Без cascade remove:
     * удалить клиента, у которого есть заказы, база не даст.
     *
     * @var Collection<int, SalesOrder>
     */
    #[ORM\OneToMany(targetEntity: SalesOrder::class, mappedBy: 'customer')]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $orders;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->orders = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    public function getCompany(): ?string
    {
        return $this->company;
    }

    public function setCompany(?string $company): static
    {
        $this->company = $company;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** Используется тестовыми данными, чтобы даты были воспроизводимыми. */
    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    /** @return Collection<int, SalesOrder> */
    public function getOrders(): Collection
    {
        return $this->orders;
    }

    /** Вызывается из конструктора SalesOrder, чтобы обе стороны связи были согласованы в памяти. */
    public function addOrder(SalesOrder $order): void
    {
        if (!$this->orders->contains($order)) {
            $this->orders->add($order);
        }
    }
}
