<?php

/*
 * Что это: DTO создания клиента через API (ЛР 8).
 * Что делает: Описывает разрешённые поля POST /api/customers и правила их проверки.
 */

declare(strict_types=1);

namespace App\Api\Dto;

use App\Entity\Customer;
use Symfony\Component\Validator\Constraints as Assert;

/** POST /api/customers. В сущность Customer попадают только эти поля. */
final class CreateCustomerRequest
{
    #[Assert\NotBlank(message: 'Укажите имя клиента.')]
    #[Assert\Length(min: 2, max: Customer::NAME_MAX, minMessage: 'Имя не короче {{ limit }} символов.', maxMessage: 'Имя не длиннее {{ limit }} символов.')]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Укажите email.')]
    #[Assert\Email(message: 'Некорректный email.')]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Length(max: Customer::PHONE_MAX, maxMessage: 'Телефон не длиннее {{ limit }} символов.')]
    public ?string $phone = null;

    #[Assert\Length(max: Customer::COMPANY_MAX, maxMessage: 'Название компании не длиннее {{ limit }} символов.')]
    public ?string $company = null;

    #[Assert\Length(max: Customer::COMMENT_MAX, maxMessage: 'Комментарий не длиннее {{ limit }} символов.')]
    public ?string $comment = null;
}
