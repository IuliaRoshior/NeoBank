-- NeoBank | 02_data.sql | PostgreSQL
-- Сначала выполните 01_schema.sql внутри базы project_neobank.
-- Только демонстрационные пользователи, счета и условные MDL; реальных денег нет.
-- Учебные пароли: USER = DemoUser!2026, ADMIN = AdminDemo!2026.
-- Для реального приложения смените демо-пароли, не публикуйте секреты.
-- Именованные записи (пользователи/счета/категории/метки) пропускаются при совпадении;
-- транзакции повторно не создаются при совпадении уникальных DEMO-описаний.

BEGIN;

-- 1. Категории: Education оставляем без операций и описания (NULL).
INSERT INTO categories (name, description) VALUES
    ('Salary', 'Заработная плата'),
    ('Freelance', 'Доходы от заказов'),
    ('Food', 'Продукты и питание'),
    ('Shopping', 'Покупки'),
    ('Bills', 'Коммунальные и регулярные платежи'),
    ('Transport', 'Транспорт'),
    ('Healthcare', 'Медицинские расходы'),
    ('Transfer', 'Внутренние переводы'),
    ('Education', NULL)
ON CONFLICT (name) DO NOTHING;

-- 2. Метки: Unused намеренно не назначается ни одной транзакции.
INSERT INTO tags (name) VALUES
    ('Important'),
    ('Recurring'),
    ('Family'),
    ('Work'),
    ('Weekend'),
    ('Savings'),
    ('Unused')
ON CONFLICT (name) DO NOTHING;

-- 3. Пользователи: София и администратор без банковских счетов.
INSERT INTO users (full_name, email, password_hash, role) VALUES
    ('Demo Administrator', 'admin@neobank.example', '$2y$10$7QGrK3SBoQ55Qk7sfnf87eV.6WvtyLvxwVsQoPkjrugGX/mI5JOee', 'ADMIN'),
    ('Ana Rusu', 'ana@neobank.example', '$2y$10$88nalAY6z94CF998E39oDeNvMc/SDpXX1MnNiHDhRJxe0KRUsXpa6', 'USER'),
    ('Mihai Popescu', 'mihai@neobank.example', '$2y$10$88nalAY6z94CF998E39oDeNvMc/SDpXX1MnNiHDhRJxe0KRUsXpa6', 'USER'),
    ('Elena Sandu', 'elena@neobank.example', '$2y$10$88nalAY6z94CF998E39oDeNvMc/SDpXX1MnNiHDhRJxe0KRUsXpa6', 'USER'),
    ('Victor Munteanu', 'victor@neobank.example', '$2y$10$88nalAY6z94CF998E39oDeNvMc/SDpXX1MnNiHDhRJxe0KRUsXpa6', 'USER'),
    ('Irina Cojocaru', 'irina@neobank.example', '$2y$10$88nalAY6z94CF998E39oDeNvMc/SDpXX1MnNiHDhRJxe0KRUsXpa6', 'USER'),
    ('Daniel Lupu', 'daniel@neobank.example', '$2y$10$88nalAY6z94CF998E39oDeNvMc/SDpXX1MnNiHDhRJxe0KRUsXpa6', 'USER'),
    ('Sofia Arama', 'sofia@neobank.example', '$2y$10$88nalAY6z94CF998E39oDeNvMc/SDpXX1MnNiHDhRJxe0KRUsXpa6', 'USER')
ON CONFLICT (email) DO NOTHING;

-- 4. Счета: user_id подставляется из таблицы users по email.
-- Счета NB-MDL-1006 и NB-MDL-1010 остаются без операций.
INSERT INTO accounts (user_id, account_number, status)
SELECT u.id, v.account_number, v.status
FROM (VALUES
    ('ana@neobank.example', 'NB-MDL-1001', 'ACTIVE'),
    ('ana@neobank.example', 'NB-MDL-1002', 'ACTIVE'),
    ('mihai@neobank.example', 'NB-MDL-1003', 'ACTIVE'),
    ('mihai@neobank.example', 'NB-MDL-1004', 'ACTIVE'),
    ('elena@neobank.example', 'NB-MDL-1005', 'ACTIVE'),
    ('elena@neobank.example', 'NB-MDL-1006', 'ACTIVE'),
    ('victor@neobank.example', 'NB-MDL-1007', 'ACTIVE'),
    ('irina@neobank.example', 'NB-MDL-1008', 'ACTIVE'),
    ('daniel@neobank.example', 'NB-MDL-1009', 'ACTIVE'),
    ('daniel@neobank.example', 'NB-MDL-1010', 'BLOCKED')
) AS v(email, account_number, status)
JOIN users AS u ON u.email = v.email
WHERE TRUE
ON CONFLICT (account_number) DO NOTHING;

-- 5. Операции: NULL в источнике означает внешнее поступление;
-- NULL в получателе означает расход. Перевод имеет оба счета.
-- Номера счетов и названия категорий преобразуются в ID при вставке.
INSERT INTO transactions
    (transaction_type, from_account_id, to_account_id, category_id, amount, operation_date, description)
SELECT v.transaction_type, src.id, dst.id, c.id, v.amount, v.operation_date, v.description
FROM (VALUES
    ('INCOME', NULL, 'NB-MDL-1001', 'Salary', 9000.00, DATE '2026-09-01', 'DEMO: Ana salary September'),
    ('INCOME', NULL, 'NB-MDL-1003', 'Salary', 11000.00, DATE '2026-09-02', 'DEMO: Mihai salary September'),
    ('INCOME', NULL, 'NB-MDL-1005', 'Salary', 8500.00, DATE '2026-09-03', 'DEMO: Elena salary September'),
    ('INCOME', NULL, 'NB-MDL-1007', 'Salary', 7200.00, DATE '2026-09-04', 'DEMO: Victor salary September'),
    ('INCOME', NULL, 'NB-MDL-1008', 'Salary', 9500.00, DATE '2026-09-05', 'DEMO: Irina salary September'),
    ('INCOME', NULL, 'NB-MDL-1009', 'Freelance', 12000.00, DATE '2026-09-06', 'DEMO: Daniel freelance September'),
    ('EXPENSE', 'NB-MDL-1001', NULL, 'Bills', 1200.00, DATE '2026-09-07', 'DEMO: Ana bills September'),
    ('EXPENSE', 'NB-MDL-1003', NULL, 'Food', 830.00, DATE '2026-09-08', 'DEMO: Mihai groceries September'),
    ('EXPENSE', 'NB-MDL-1005', NULL, 'Transport', 600.00, DATE '2026-09-09', 'DEMO: Elena transport September'),
    ('EXPENSE', 'NB-MDL-1007', NULL, 'Food', 500.00, DATE '2026-09-10', 'DEMO: Victor groceries September'),
    ('EXPENSE', 'NB-MDL-1008', NULL, 'Shopping', 1700.00, DATE '2026-09-11', 'DEMO: Irina shopping September'),
    ('EXPENSE', 'NB-MDL-1009', NULL, 'Healthcare', 1200.00, DATE '2026-09-12', 'DEMO: Daniel clinic September'),
    ('TRANSFER', 'NB-MDL-1001', 'NB-MDL-1002', 'Transfer', 2000.00, DATE '2026-09-13', 'DEMO: Ana savings September'),
    ('TRANSFER', 'NB-MDL-1003', 'NB-MDL-1004', 'Transfer', 2500.00, DATE '2026-09-14', 'DEMO: Mihai savings September'),
    ('TRANSFER', 'NB-MDL-1009', 'NB-MDL-1001', 'Transfer', 850.00, DATE '2026-09-15', 'DEMO: Daniel pays Ana September'),
    ('TRANSFER', 'NB-MDL-1008', 'NB-MDL-1005', 'Transfer', 900.00, DATE '2026-09-16', 'DEMO: Irina pays Elena September'),
    ('EXPENSE', 'NB-MDL-1001', NULL, 'Food', 740.00, DATE '2026-09-17', 'DEMO: Ana groceries September'),
    ('EXPENSE', 'NB-MDL-1003', NULL, 'Transport', 310.00, DATE '2026-09-18', 'DEMO: Mihai transport September'),
    ('INCOME', NULL, 'NB-MDL-1001', 'Salary', 9200.00, DATE '2026-10-01', 'DEMO: Ana salary October'),
    ('INCOME', NULL, 'NB-MDL-1003', 'Salary', 11200.00, DATE '2026-10-02', 'DEMO: Mihai salary October'),
    ('INCOME', NULL, 'NB-MDL-1005', 'Salary', 8700.00, DATE '2026-10-03', 'DEMO: Elena salary October'),
    ('INCOME', NULL, 'NB-MDL-1007', 'Salary', 7600.00, DATE '2026-10-04', 'DEMO: Victor salary October'),
    ('INCOME', NULL, 'NB-MDL-1008', 'Salary', 9800.00, DATE '2026-10-05', 'DEMO: Irina salary October'),
    ('INCOME', NULL, 'NB-MDL-1009', 'Freelance', 4500.00, DATE '2026-10-06', 'DEMO: Daniel freelance October'),
    ('EXPENSE', 'NB-MDL-1001', NULL, 'Bills', 1200.00, DATE '2026-10-07', 'DEMO: Ana bills October'),
    ('EXPENSE', 'NB-MDL-1003', NULL, 'Food', 920.00, DATE '2026-10-08', 'DEMO: Mihai groceries October'),
    ('EXPENSE', 'NB-MDL-1005', NULL, 'Shopping', 560.00, DATE '2026-10-09', 'DEMO: Elena shopping October'),
    ('EXPENSE', 'NB-MDL-1007', NULL, 'Transport', 400.00, DATE '2026-10-10', 'DEMO: Victor transport October'),
    ('EXPENSE', 'NB-MDL-1008', NULL, 'Healthcare', 700.00, DATE '2026-11-03', 'DEMO: Irina pharmacy November'),
    ('TRANSFER', 'NB-MDL-1001', 'NB-MDL-1003', 'Transfer', 1500.00, DATE '2026-11-04', 'DEMO: Ana pays Mihai November'),
    ('TRANSFER', 'NB-MDL-1007', 'NB-MDL-1008', 'Transfer', 600.00, DATE '2026-11-05', 'DEMO: Victor pays Irina November'),
    ('EXPENSE', 'NB-MDL-1009', NULL, 'Shopping', 1700.00, DATE '2026-11-06', 'DEMO: Daniel shopping November'),
    ('TRANSFER', 'NB-MDL-1005', 'NB-MDL-1002', 'Transfer', 2500.00, DATE '2026-11-07', 'DEMO: Elena pays Ana savings November'),
    ('INCOME', NULL, 'NB-MDL-1009', 'Freelance', 1500.00, DATE '2026-11-09', 'DEMO: Daniel freelance November')
) AS v (transaction_type, from_number, to_number, category_name, amount, operation_date, description)
LEFT JOIN accounts AS src ON src.account_number = v.from_number
LEFT JOIN accounts AS dst ON dst.account_number = v.to_number
JOIN categories AS c ON c.name = v.category_name
WHERE NOT EXISTS (
    SELECT 1 FROM transactions AS existing
    WHERE existing.description = v.description
);

-- 6. Промежуточная таблица M:N: 20 связей, tagged_at заполняется DEFAULT.
INSERT INTO transaction_tags (transaction_id, tag_id)
SELECT t.id, g.id
FROM (VALUES
    ('DEMO: Ana salary September', 'Recurring'),
    ('DEMO: Ana salary September', 'Work'),
    ('DEMO: Mihai salary September', 'Recurring'),
    ('DEMO: Elena salary September', 'Recurring'),
    ('DEMO: Daniel freelance September', 'Work'),
    ('DEMO: Ana bills September', 'Recurring'),
    ('DEMO: Mihai groceries September', 'Weekend'),
    ('DEMO: Irina shopping September', 'Weekend'),
    ('DEMO: Daniel clinic September', 'Important'),
    ('DEMO: Ana savings September', 'Savings'),
    ('DEMO: Mihai savings September', 'Savings'),
    ('DEMO: Daniel pays Ana September', 'Family'),
    ('DEMO: Irina pays Elena September', 'Family'),
    ('DEMO: Ana groceries September', 'Weekend'),
    ('DEMO: Ana salary October', 'Recurring'),
    ('DEMO: Daniel freelance October', 'Work'),
    ('DEMO: Ana bills October', 'Recurring'),
    ('DEMO: Elena shopping October', 'Weekend'),
    ('DEMO: Ana pays Mihai November', 'Family'),
    ('DEMO: Elena pays Ana savings November', 'Savings')
) AS v (transaction_description, tag_name)
JOIN transactions AS t ON t.description = v.transaction_description
JOIN tags AS g ON g.name = v.tag_name
WHERE TRUE -- устраняет неоднозначность разбора INSERT ... SELECT ... ON CONFLICT
ON CONFLICT (transaction_id, tag_id) DO NOTHING;

COMMIT;

-- Проверяем количество строк в каждой таблице.
SELECT table_name, row_count
FROM (
    SELECT 'users' AS table_name, COUNT(*) AS row_count FROM users
    UNION ALL
    SELECT 'accounts' AS table_name, COUNT(*) AS row_count FROM accounts
    UNION ALL
    SELECT 'categories' AS table_name, COUNT(*) AS row_count FROM categories
    UNION ALL
    SELECT 'tags' AS table_name, COUNT(*) AS row_count FROM tags
    UNION ALL
    SELECT 'transactions' AS table_name, COUNT(*) AS row_count FROM transactions
    UNION ALL
    SELECT 'transaction_tags' AS table_name, COUNT(*) AS row_count FROM transaction_tags
) AS counts;

-- Проверяем суммарный объём: ожидаем не меньше 88 строк.
SELECT (SELECT COUNT(*) FROM users)
     + (SELECT COUNT(*) FROM accounts)
     + (SELECT COUNT(*) FROM categories)
     + (SELECT COUNT(*) FROM tags)
     + (SELECT COUNT(*) FROM transactions)
     + (SELECT COUNT(*) FROM transaction_tags) AS total_rows;

-- Проверяем отображение операций и счетов (для преподавателя).
SELECT t.id, t.operation_date, t.transaction_type,
       src.account_number AS from_account,
       dst.account_number AS to_account,
       c.name AS category, t.amount, t.description
FROM transactions AS t
LEFT JOIN accounts AS src ON src.id = t.from_account_id
LEFT JOIN accounts AS dst ON dst.id = t.to_account_id
JOIN categories AS c ON c.id = t.category_id
ORDER BY t.operation_date, t.id;
