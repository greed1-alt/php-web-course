<?php

/*
 * Что это: Тексты SQL-запросов (ЛР 2).
 * Что делает: Хранит запросы только с плейсхолдерами «?», без подстановки данных пользователя; их используют и
 *   PDO, и MySQLi.
 */

declare(strict_types=1);

namespace App\Repository;

/**
 * Тексты SQL-запросов. Только плейсхолдеры "?", никакой конкатенации
 * пользовательских значений. Один и тот же SQL используют PDO и MySQLi.
 */
final class Sql
{
    public const string CUSTOMER_FIND = 'SELECT id, name, email, created_at FROM customers WHERE id = ?';
    public const string CUSTOMER_ALL = 'SELECT id, name, email, created_at FROM customers ORDER BY id';
    public const string CUSTOMER_BY_EMAIL = 'SELECT id, name, email, created_at FROM customers WHERE email = ?';
    public const string CUSTOMER_INSERT = 'INSERT INTO customers (name, email) VALUES (?, ?)';
    public const string CUSTOMER_UPDATE = 'UPDATE customers SET name = ?, email = ? WHERE id = ?';
    public const string CUSTOMER_DELETE = 'DELETE FROM customers WHERE id = ?';

    public const string ORDER_INSERT = 'INSERT INTO orders (customer_id, status, total_cents) VALUES (?, ?, 0)';
    public const string ITEM_INSERT = 'INSERT INTO order_items (order_id, title, quantity, price_cents) VALUES (?, ?, ?, ?)';
    public const string ORDER_SET_TOTAL = 'UPDATE orders SET total_cents = ? WHERE id = ?';

    public const string REPORT_CUSTOMER_ORDERS =
        'SELECT id, status, total_cents, created_at FROM orders WHERE customer_id = ? ORDER BY created_at DESC, id DESC';
    public const string REPORT_ORDER_COUNT = 'SELECT COUNT(*) FROM orders WHERE customer_id = ?';
    public const string REPORT_ORDER_TOTAL = 'SELECT COALESCE(SUM(total_cents), 0) FROM orders WHERE customer_id = ?';
    public const string REPORT_WITHOUT_ORDERS =
        'SELECT c.id, c.name, c.email FROM customers c LEFT JOIN orders o ON o.customer_id = c.id WHERE o.id IS NULL ORDER BY c.id';
    public const string REPORT_TOP =
        "SELECT c.id, c.name, c.email, COUNT(o.id) AS orders_count, SUM(o.total_cents) AS turnover_cents
         FROM customers c
         INNER JOIN orders o ON o.customer_id = c.id
         WHERE o.status = 'completed'
         GROUP BY c.id, c.name, c.email
         ORDER BY turnover_cents DESC
         LIMIT ?";

    public const int DUPLICATE_KEY = 1062; // код ошибки MySQL "Duplicate entry"
}
