-- NeoBank | 02_data.sql | PostgreSQL
-- First, execute 01_schema.sql in the project_neobank database.
-- Demo users, accounts and simulated MDL only; no real money is involved.
-- Demo passwords: USER = DemoUser!2026, ADMIN = AdminDemo!2026.
-- For a real application, change the demo passwords and do not publish secrets.
-- Named records (users/accounts/categories/tags) are skipped if a matching record exists;
-- transactions are not recreated if their unique DEMO descriptions match.

BEGIN;

-- 1. Categories: Education is left without transactions or a description (NULL).
INSERT INTO categories (name, description) VALUES
    ('Salary', 'Salary income'),
    ('Freelance', 'Freelance income'),
    ('Food', 'Groceries and dining'),
    ('Shopping', 'Shopping expenses'),
    ('Bills', 'Utilities and recurring payments'),
    ('Transport', 'Transportation'),
    ('Healthcare', 'Healthcare expenses'),
    ('Transfer', 'Internal transfers'),
    ('Education', NULL)
ON CONFLICT (name) DO UPDATE
SET description = EXCLUDED.description;

-- 2. Tags: Unused is intentionally not assigned to any transaction.
INSERT INTO tags (name) VALUES
    ('Important'),
    ('Recurring'),
    ('Family'),
    ('Work'),
    ('Weekend'),
    ('Savings'),
    ('Unused')
ON CONFLICT (name) DO NOTHING;

-- 3. Users: Sofia and the administrator have no bank accounts.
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

INSERT INTO accounts (user_id, account_number, status)
SELECT u.id, 'NB-ADMIN-' || u.id, 'ACTIVE'
FROM users AS u
WHERE u.role = 'ADMIN'
AND NOT EXISTS (
    SELECT 1
    FROM accounts AS a
    WHERE a.user_id = u.id
);

-- 4. Accounts: user_id is retrieved from the users table by email.
-- Accounts NB-MDL-1006 and NB-MDL-1010 have no transactions.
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

-- 5. Transactions: NULL in the source account indicates incoming funds from an external source;
-- NULL in the destination account indicates an expense. A transfer has both accounts.
-- Account numbers and category names are resolved to IDs during insertion.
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

-- 6. M:N junction table: 20 associations; tagged_at is populated using DEFAULT.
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
WHERE TRUE -- resolves parsing ambiguity in INSERT ... SELECT ... ON CONFLICT
ON CONFLICT (transaction_id, tag_id) DO NOTHING;

COMMIT;

-- Verify the number of rows in each table.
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

-- Verify the total row count: at least 88 rows are expected.
SELECT (SELECT COUNT(*) FROM users)
     + (SELECT COUNT(*) FROM accounts)
     + (SELECT COUNT(*) FROM categories)
     + (SELECT COUNT(*) FROM tags)
     + (SELECT COUNT(*) FROM transactions)
     + (SELECT COUNT(*) FROM transaction_tags) AS total_rows;

-- Verify the display of transactions and accounts (for the instructor).
SELECT t.id, t.operation_date, t.transaction_type,
       src.account_number AS from_account,
       dst.account_number AS to_account,
       c.name AS category, t.amount, t.description
FROM transactions AS t
LEFT JOIN accounts AS src ON src.id = t.from_account_id
LEFT JOIN accounts AS dst ON dst.id = t.to_account_id
JOIN categories AS c ON c.id = t.category_id
ORDER BY t.operation_date, t.id;
