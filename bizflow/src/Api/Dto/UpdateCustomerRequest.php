<?php

/*
 * Что это: DTO изменения клиента через API (ЛР 8).
 * Что делает: Описывает поля PATCH /api/customers/{id}; меняются только переданные, имя и email нельзя
 *   обнулить.
 */

declare(strict_types=1);

namespace App\Api\Dto;

use App\Api\ProvidedFieldsAwareInterface;
use App\Entity\Customer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** PATCH /api/customers/{id}: меняются только переданные поля. */
final class UpdateCustomerRequest implements ProvidedFieldsAwareInterface
{
    #[Assert\NotBlank(message: 'Имя не может быть пустым.', allowNull: true)]
    #[Assert\Length(min: 2, max: Customer::NAME_MAX, minMessage: 'Имя не короче {{ limit }} символов.', maxMessage: 'Имя не длиннее {{ limit }} символов.')]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Email не может быть пустым.', allowNull: true)]
    #[Assert\Email(message: 'Некорректный email.')]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Length(max: Customer::PHONE_MAX, maxMessage: 'Телефон не длиннее {{ limit }} символов.')]
    public ?string $phone = null;

    #[Assert\Length(max: Customer::COMPANY_MAX, maxMessage: 'Название компании не длиннее {{ limit }} символов.')]
    public ?string $company = null;

    #[Assert\Length(max: Customer::COMMENT_MAX, maxMessage: 'Комментарий не длиннее {{ limit }} символов.')]
    public ?string $comment = null;

    /** @var list<string> */
    private array $provided = [];

    public function setProvidedFields(array $fields): void
    {
        $this->provided = $fields;
    }

    public function isProvided(string $field): bool
    {
        return in_array($field, $this->provided, true);
    }

    /** Имя и email обязательны у клиента: передать их как null нельзя. */
    #[Assert\Callback]
    public function validateRequiredNotNull(ExecutionContextInterface $context): void
    {
        foreach (['name' => 'Имя не может быть пустым.', 'email' => 'Email не может быть пустым.'] as $field => $message) {
            if ($this->isProvided($field) && $this->{$field} === null) {
                $context->buildViolation($message)->atPath($field)->addViolation();
            }
        }
        if ($this->provided === []) {
            $context->buildViolation('Передайте хотя бы одно поле.')->addViolation();
        }
    }
}
