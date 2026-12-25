-- Что это: Тестовые данные (ЛР 2).
-- Что делает: Заполняет базу клиентами-организациями и заказами подписок Parsimony для проверки запросов.

-- Тестовые данные Parsimony: 10 клиентов-организаций, 15 заказов подписок и модулей задачника
-- (клиенты 9 и 10 без заказов). Цены в центах/копейках.
USE bizflow;

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE order_items;
TRUNCATE TABLE orders;
TRUNCATE TABLE customers;
SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO customers (id, name, email) VALUES
(1,  'Иван Иванов',      'ivan@example.com'),
(2,  'Пётр Петров',      'petr@example.com'),
(3,  'Анна Сидорова',    'anna@example.com'),
(4,  'Мария Кузнецова',  'maria@example.com'),
(5,  'Олег Смирнов',     'oleg@example.com'),
(6,  'Елена Попова',     'elena@example.com'),
(7,  'Дмитрий Волков',   'dmitry@example.com'),
(8,  'Ольга Морозова',   'olga@example.com'),
(9,  'Сергей Новиков',   'sergey@example.com'),
(10, 'Татьяна Фёдорова', 'tatiana@example.com');

INSERT INTO orders (id, customer_id, status, created_at) VALUES
(1,  1, 'completed', '2026-09-01 10:00:00'),
(2,  1, 'completed', '2026-09-15 12:30:00'),
(3,  1, 'new',       '2026-10-02 09:15:00'),
(4,  2, 'completed', '2026-09-05 14:00:00'),
(5,  2, 'cancelled', '2026-09-20 16:45:00'),
(6,  3, 'completed', '2026-09-07 11:20:00'),
(7,  3, 'completed', '2026-10-01 13:10:00'),
(8,  4, 'completed', '2026-09-10 15:00:00'),
(9,  4, 'paid',      '2026-10-05 10:40:00'),
(10, 5, 'completed', '2026-09-12 17:30:00'),
(11, 5, 'completed', '2026-10-08 18:00:00'),
(12, 6, 'completed', '2026-09-18 09:50:00'),
(13, 7, 'new',       '2026-10-10 12:00:00'),
(14, 8, 'completed', '2026-09-25 19:15:00'),
(15, 8, 'completed', '2026-10-12 08:30:00');

INSERT INTO order_items (order_id, title, quantity, price_cents) VALUES
(1,  'Parsimony Personal — 1 месяц', 1, 10000),
(2,  'Parsimony Team — 5 мест на месяц',    1, 32000),
(2,  'Шаблон проекта',         2,  1500),
(3,  'Модуль «Метки и фильтры Pro»',       1,  4500),
(4,  'Parsimony Business — 20 мест на месяц',      1, 89000),
(5,  'Модуль «Канбан-доски Pro»',       1, 15000),
(6,  'Модуль «Диаграмма Ганта»',          1,  7000),
(6,  'Модуль «Учёт времени»',            1,  9000),
(7,  'Гостевой доступ, 1 место',     3,   800),
(8,  'Хранилище +100 ГБ',            2,  8500),
(9,  'Интеграция с календарями',      1,  6000),
(10, 'Обучение команды: вебинар',          1, 21000),
(11, 'Автоматизации: 100 запусков',         4,  3500),
(12, 'Единый вход SSO',     1, 45000),
(13, 'Архив задач, месяц',        5,   900),
(14, 'Внедрение: настройка пространства',     1, 38000),
(15, 'Шаблон отчёта',               2,  1200),
(15, 'Метка приоритета Pro',     2,   600);

-- Итог заказа = сумма позиций
UPDATE orders o
SET total_cents = (SELECT COALESCE(SUM(i.quantity * i.price_cents), 0) FROM order_items i WHERE i.order_id = o.id);
