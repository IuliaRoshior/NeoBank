-- NeoBank: учебная банковская система
-- PostgreSQL. Выполнять внутри уже созданной базы project_neobank.
-- Скрипт предназначен для первого запуска на пустой базе.

BEGIN;

-- 1. Пользователи: клиенты и администраторы.
CREATE TABLE users (
    id SERIAL PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(10) NOT NULL DEFAULT 'USER',
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_users_name CHECK (LENGTH(TRIM(full_name)) > 0),
    CONSTRAINT chk_users_role CHECK (role IN ('USER', 'ADMIN'))
);

-- 2. Банковские счета. Один пользователь может иметь несколько счетов.
CREATE TABLE accounts (
    id SERIAL PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    account_number VARCHAR(24) NOT NULL UNIQUE,
    currency CHAR(3) NOT NULL DEFAULT 'MDL',
    opened_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_accounts_currency CHECK (currency = 'MDL')
);

-- 3. Категории финансовых операций.
CREATE TABLE categories (
    id SERIAL PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    description VARCHAR(255),
    CONSTRAINT chk_categories_name CHECK (LENGTH(TRIM(name)) > 0)
);

-- 4. Доходы, расходы и переводы.
-- INCOME: поступление на to_account_id.
-- EXPENSE: списание с from_account_id.
-- TRANSFER: перевод с from_account_id на to_account_id.
CREATE TABLE transactions (
    id SERIAL PRIMARY KEY,
    transaction_type VARCHAR(10) NOT NULL,
    from_account_id INTEGER REFERENCES accounts(id) ON DELETE RESTRICT,
    to_account_id INTEGER REFERENCES accounts(id) ON DELETE RESTRICT,
    category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE RESTRICT,
    amount NUMERIC(14, 2) NOT NULL,
    operation_date DATE NOT NULL DEFAULT CURRENT_DATE,
    description VARCHAR(255),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_transactions_type CHECK (
        transaction_type IN ('INCOME', 'EXPENSE', 'TRANSFER')
    ),
    CONSTRAINT chk_transactions_amount CHECK (amount > 0)
);

-- 5. Метки, например «важное» или «регулярное».
CREATE TABLE tags (
    id SERIAL PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    CONSTRAINT chk_tags_name CHECK (LENGTH(TRIM(name)) > 0)
);

-- 6. Промежуточная таблица для связи M:N.
-- tagged_at является атрибутом связи.
CREATE TABLE transaction_tags (
    transaction_id INTEGER NOT NULL REFERENCES transactions(id) ON DELETE CASCADE,
    tag_id INTEGER NOT NULL REFERENCES tags(id) ON DELETE RESTRICT,
    tagged_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (transaction_id, tag_id)
);

-- ALTER TABLE № 1: добавляем статус банковского счета.
ALTER TABLE accounts
    ADD COLUMN status VARCHAR(10) NOT NULL DEFAULT 'ACTIVE'
    CONSTRAINT chk_accounts_status CHECK (status IN ('ACTIVE', 'BLOCKED'));

-- ALTER TABLE № 2: запрещаем нелогичные направления движения денег.
ALTER TABLE transactions
    ADD CONSTRAINT chk_transactions_account_rules CHECK (
        (transaction_type = 'INCOME'
            AND from_account_id IS NULL
            AND to_account_id IS NOT NULL)
        OR
        (transaction_type = 'EXPENSE'
            AND from_account_id IS NOT NULL
            AND to_account_id IS NULL)
        OR
        (transaction_type = 'TRANSFER'
            AND from_account_id IS NOT NULL
            AND to_account_id IS NOT NULL
            AND from_account_id <> to_account_id)
    );

-- Индексы для поиска истории операций.
CREATE INDEX idx_accounts_user_id ON accounts(user_id);
CREATE INDEX idx_transactions_from_account ON transactions(from_account_id);
CREATE INDEX idx_transactions_to_account ON transactions(to_account_id);
CREATE INDEX idx_transactions_category ON transactions(category_id);
CREATE INDEX idx_transactions_date ON transactions(operation_date);
CREATE INDEX idx_transaction_tags_tag ON transaction_tags(tag_id);

COMMIT;
