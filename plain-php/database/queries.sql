-- Что это: Учебные SQL-запросы (ЛР 2).
-- Что делает: Выборки с JOIN, GROUP BY и подзапросами: заказы клиента, суммы, клиенты без заказов, топ
--   клиентов.

-- Отчётные SQL-запросы лабораторной 2 (можно выполнять в песочнице / MySQL Workbench)
USE bizflow;

-- 1. Список клиентов
SELECT id, name, email, created_at FROM customers ORDER BY id;

-- 2. Поиск клиента по email
SELECT * FROM customers WHERE email = 'ivan@example.com';

-- 3. Заказы клиента
SELECT id, status, total_cents, created_at FROM orders WHERE customer_id = 1 ORDER BY created_at DESC;

-- 4. Сумма заказов клиента
SELECT COALESCE(SUM(total_cents), 0) AS total_cents FROM orders WHERE customer_id = 1;

-- 5. Количество заказов клиента
SELECT COUNT(*) AS orders_count FROM orders WHERE customer_id = 1;

-- 6. Клиенты без заказов
SELECT c.id, c.name, c.email
FROM customers c
LEFT JOIN orders o ON o.customer_id = c.id
WHERE o.id IS NULL;

-- 7. Топ-5 клиентов по сумме выполненных заказов
SELECT c.id, c.name, COUNT(o.id) AS orders_count, SUM(o.total_cents) AS turnover_cents
FROM customers c
INNER JOIN orders o ON o.customer_id = c.id
WHERE o.status = 'completed'
GROUP BY c.id, c.name
ORDER BY turnover_cents DESC
LIMIT 5;

-- 8. Заказы с именами клиентов (INNER JOIN)
SELECT o.id AS order_id, c.name AS customer_name, c.email, o.status, o.total_cents
FROM orders o
INNER JOIN customers c ON o.customer_id = c.id;

-- 9. Количество заказов и оборот по каждому клиенту (LEFT JOIN + GROUP BY)
SELECT c.id, c.name, COUNT(o.id) AS total_orders, COALESCE(SUM(o.total_cents), 0) AS total_spent_cents
FROM customers c
LEFT JOIN orders o ON c.id = o.customer_id
GROUP BY c.id, c.name
ORDER BY total_spent_cents DESC;
