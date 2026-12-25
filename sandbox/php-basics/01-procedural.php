<?php

/*
 * Что это: Учебная песочница PHP, процедурный стиль (ЛР 3).
 * Что делает: Показывает переменные, массивы, циклы, условия и функции на данных клиентов Parsimony;
 *   запускается из консоли.
 */

declare(strict_types=1);

// Переменные: начинаются с $, тип определяется значением
$appName = 'Parsimony';     // string
$maxCustomers = 100;      // int
$price = 125.50;          // float
$isDebug = true;          // bool
$value = null;            // null

echo $appName . PHP_EOL;

// Список значений и ассоциативный массив (ключ => значение)
$statuses = ['new', 'paid', 'cancelled'];

$customers = [
    ['id' => 1, 'name' => 'Иван Иванов', 'email' => 'ivan@example.com'],
    ['id' => 2, 'name' => 'Анна Смирнова', 'email' => 'anna@example.com'],
];

// Цикл
foreach ($customers as $customer) {
    echo $customer['id'] . ': ' . $customer['name'] . PHP_EOL;
}

// Условие
if ($customers[0]['id'] > 0) {
    echo 'Корректный id' . PHP_EOL;
} else {
    echo 'Некорректный id' . PHP_EOL;
}

// Функция с типами: принимает array и int, возвращает array или null (?array)
function findCustomerById(array $customers, int $id): ?array
{
    foreach ($customers as $customer) {
        if ($customer['id'] === $id) {
            return $customer;
        }
    }

    return null;
}

$customer = findCustomerById($customers, 2);

if ($customer === null) {
    echo 'Клиент не найден' . PHP_EOL;
} else {
    echo $customer['name'] . PHP_EOL;
}

echo 'Статусов заказа: ' . count($statuses) . ', максимум клиентов: ' . $maxCustomers . PHP_EOL;
