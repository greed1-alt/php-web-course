<?php

/*
 * Что это: Сервис клиентов для API (ЛР 8).
 * Что делает: Создаёт и изменяет клиентов, следит за уникальностью email.
 */

declare(strict_types=1);

namespace App\Service;

use App\Api\Dto\CreateCustomerRequest;
use App\Api\Dto\UpdateCustomerRequest;
use App\Entity\Customer;
use App\Exception\DuplicateCustomerEmailException;
use App\Repository\CustomerRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/** Создание и изменение клиентов из API. Email уникален: повтор — DuplicateCustomerEmailException (HTTP 409). */
final readonly class CustomerService
{
    public function __construct(
        private CustomerRepository $customers,
        private EntityManagerInterface $em,
    ) {
    }

    public function create(CreateCustomerRequest $request): Customer
    {
        $email = mb_strtolower(trim((string) $request->email));
        $this->assertEmailIsFree($email, null);

        $customer = (new Customer())
            ->setName(trim((string) $request->name))
            ->setEmail($email)
            ->setPhone($request->phone)
            ->setCompany($request->company)
            ->setComment($request->comment);
        $this->save($customer);

        return $customer;
    }

    /** Меняются только поля, которые пришли в запросе. */
    public function update(Customer $customer, UpdateCustomerRequest $request): void
    {
        if ($request->isProvided('name')) {
            $customer->setName(trim((string) $request->name));
        }
        if ($request->isProvided('email')) {
            $email = mb_strtolower(trim((string) $request->email));
            $this->assertEmailIsFree($email, $customer);
            $customer->setEmail($email);
        }
        foreach (['phone' => 'setPhone', 'company' => 'setCompany', 'comment' => 'setComment'] as $field => $setter) {
            if ($request->isProvided($field)) {
                $customer->{$setter}($request->{$field});
            }
        }
        $this->save($customer);
    }

    private function assertEmailIsFree(string $email, ?Customer $current): void
    {
        $existing = $this->customers->findOneBy(['email' => $email]);
        if ($existing !== null && $existing !== $current) {
            throw new DuplicateCustomerEmailException($email);
        }
    }

    /** Повтор email между проверкой и сохранением (два запроса одновременно) ловит уникальный индекс БД. */
    private function save(Customer $customer): void
    {
        try {
            $this->em->persist($customer);
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw new DuplicateCustomerEmailException((string) $customer->getEmail());
        }
    }
}
