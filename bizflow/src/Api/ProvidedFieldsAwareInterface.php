<?php

/*
 * Что это: Интерфейс DTO для PATCH (ЛР 8).
 * Что делает: Позволяет отличить поле, которое не передали, от поля, переданного как null.
 */

declare(strict_types=1);

namespace App\Api;

/** DTO для PATCH: нужно отличать «поле не передано» от «передано null». */
interface ProvidedFieldsAwareInterface
{
    /** @param list<string> $fields */
    public function setProvidedFields(array $fields): void;

    public function isProvided(string $field): bool;
}
