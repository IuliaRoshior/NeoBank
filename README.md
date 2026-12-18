# NeoBank — PHP Banking Application

**NeoBank** is an educational, server-side web application built with PHP 8.1+ and PostgreSQL. It operates with virtual funds and **does not provide real banking services**. The project demonstrates web development fundamentals, relational database management, session handling, and CRUD operations.

## Features

- **Public homepage** — dynamically displays account and transaction statistics and categories retrieved from PostgreSQL using server-side rendering.
- **User registration** — password hashing (`password_hash`) and automatic virtual account creation.
- **Authentication** — secure password verification (`password_verify`) and session-based login and logout.
- **Protected dashboard** — account management, calculated balances, and recent transactions.
- **Financial operations** — virtual income, expenses, and transfers with client-side and server-side validation.
- **Transaction history** — filtering by transaction type, date, amount, and description (`history.php`).
- **Administration panel** — user overview, administrator creation, and full CRUD functionality for transaction categories.
- **Security measures** — CSRF protection for POST forms, parameterized SQL queries, and HTML escaping.
- **Mathematical CAPTCHA** — server-side verification on registration and login forms, with single-use challenges and a five-minute expiration period.

## Requirements

- PHP **8.1 or higher** (`match` expressions, strict typing, and named arguments).
- PHP extensions `pdo_pgsql`, optionally `pgsql`, and support for `openssl` and `random_bytes`.
- PostgreSQL with a `project_neobank` database containing the original project tables.
- SQL files `neobank_01_schema.sql` and `neobank_02_data_fixed.sql` are original database development materials included in the `database/` directory for convenience.

## Installation and Setup — Windows

### 1. Initialize the database

Open the `project_neobank` database in DBeaver and execute the following SQL scripts in order:

- `database/01_schema.sql`
- `database/02_data.sql`

**Do not execute the schema script again if the tables already exist.** The sample data script is designed to support repeated execution. However, creating a backup is recommended.

### 2. Verify the PHP installation

Run the following commands:

```powershell
php -v
php -m
```

Ensure that `pdo_pgsql` is enabled.

If the extension is missing, locate the active `php.ini` configuration file:

```powershell
php --ini
```

Enable the extension and restart PHP.

```ini
extension=pdo_pgsql
```

### 3. Configure the database connection

Copy the example configuration file:

```powershell
Copy-Item config.local.php.example config.local.php
```

Enter your PostgreSQL credentials in `config.local.php`.

**Never commit this file to GitHub or expose database credentials publicly.**

### 4. Start the development server

Run the following command from the project root directory:

```powershell
php -S localhost:8000 -t public
```

### 5. Open the application

Navigate to [http://localhost:8000/](http://localhost:8000/).

The built-in PHP development server should not be used for production deployment.

## Demo Accounts

The following accounts are available after successfully importing `02_data.sql`.

| Role | Email | Password |
|---|---|---|
| ADMIN | `admin@neobank.example` | `AdminDemo!2026` |
| USER | `ana@neobank.example` | `DemoUser!2026` |

These credentials are intended exclusively for local demonstration and testing.

## Project Structure

```text
NeoBank/
├── app/
│   ├── db.php
│   ├── security.php
│   ├── finance.php
│   └── view.php
├── public/
│   ├── assets/
│   ├── index.php
│   ├── register.php
│   ├── login.php
│   ├── logout.php
│   ├── dashboard.php
│   ├── operation.php
│   ├── history.php
│   └── admin.php
├── database/
│   ├── 01_schema.sql
│   └── 02_data.sql
├── config.local.php.example
└── config.local.php
```

| File / Directory | Description |
|---|---|
| `public/index.php` | Public homepage |
| `public/register.php` | User registration |
| `public/login.php` | User authentication |
| `public/logout.php` | Session termination |
| `public/dashboard.php` | Personal dashboard |
| `public/operation.php` | Financial transaction processing |
| `public/history.php` | Transaction history and filtering |
| `public/admin.php` | Protected administration panel |
| `app/db.php` | PDO database connection and configuration |
| `app/security.php` | Session management, CSRF protection, role verification, and output escaping |
| `app/finance.php` | Financial calculations, balance management, and transfers with row-level locking |
| `app/view.php` | Shared HTML templates |
| `public/assets/` | CSS and JavaScript resources |
| `database/` | Database schema and sample data |

## Testing Scenarios

1. Open the homepage without authentication and verify that all three dynamic indicators are retrieved from the database.
2. Register a new user and verify that a virtual account is automatically created.
3. Create an `INCOME` transaction specifying the amount, date, and category.
4. Create an `EXPENSE` transaction with an amount below the available balance and verify the balance reduction.
5. Attempt to withdraw more than the available balance and verify that an appropriate error message is displayed.
6. Perform a `TRANSFER` to another test account and verify both transaction histories and account balances.
7. Apply different filters on the transaction history page.
8. Log in as an administrator and perform the following operations:
   - Create a category.
   - Rename a category.
   - Delete a category without associated transactions.
   - Create another administrator.
9. Verify that a regular `USER` is denied access when attempting to navigate directly to `/admin.php`.

## Database Architecture

The relational database consists of six tables.

| Table | Purpose |
|---|---|
| `users` | User information, authentication credentials, and roles |
| `accounts` | Virtual bank accounts |
| `categories` | Transaction categories |
| `transactions` | Financial operations |
| `tags` | Transaction labels |
| `transaction_tags` | Many-to-many relationships between transactions and tags |

### Relationships

- `users` → `accounts` — One-to-Many (1:N)
- `accounts` → `transactions` — One-to-Many (1:N)
- `categories` → `transactions` — One-to-Many (1:N)
- `transactions` ↔ `tags` — Many-to-Many (M:N)

The many-to-many relationship is implemented through the `transaction_tags` junction table, which includes an additional `tagged_at` attribute.

### Transaction Types

| Type | Description |
|---|---|
| `INCOME` | Incoming funds |
| `EXPENSE` | Outgoing funds |
| `TRANSFER` | Transfer between virtual accounts |

Each transaction record represents the direction of fund movement.

Account balances are calculated dynamically using the following formula:

```text
Account Balance = Total Incoming Funds - Total Outgoing Funds
```

## Security

The application implements several security mechanisms.

- Password hashing and verification.
- Session-based authentication.
- Server-side role-based access control (RBAC).
- CSRF token protection.
- Parameterized SQL queries using PDO.
- HTML output escaping.
- Client-side and server-side input validation.
- Database transactions.
- Row-level locking.
- Single-use mathematical CAPTCHA.

### Transaction Integrity and Concurrency Control

The application uses PostgreSQL row-level locking through `SELECT ... FOR UPDATE` to lock affected accounts during financial operations.

Balance calculation and transaction insertion are performed within a single PostgreSQL transaction to maintain data consistency during concurrent operations.

## Project Limitations

NeoBank is an educational project designed to demonstrate backend development and relational database principles.

The application does not implement:

- Real banking accounts or financial transfers.
- External payment gateway integration.
- Transaction idempotency mechanisms.
- Two-factor authentication (2FA).
- Comprehensive administrator activity auditing.
- Password recovery functionality.

Additional security auditing and rate limiting are required before any public deployment. All demonstration accounts and credentials must be removed before deployment.

Category management is global and restricted to administrators, while regular users can only access their own financial transactions.

## CAPTCHA Implementation

The `/login.php` and `/register.php` pages include a mathematical CAPTCHA challenge.

For example:

```text
What is 4 + 7?
```

The expected answer is stored in the server-side PHP session and is never exposed in the HTML source.

Each CAPTCHA challenge:

- Is valid for five minutes.
- Can only be used once.
- Is verified on the server.
- Is regenerated after an incorrect answer.

**Important:** This implementation demonstrates server-side validation for educational purposes. Mathematical CAPTCHA can be bypassed by modern automated bots.

A production environment would require stronger anti-bot protection, such as Cloudflare Turnstile with server-side token verification, combined with login rate limiting.

## Code Documentation

The project follows PHPDoc documentation conventions.

PHP functions include documentation blocks describing:

- Function purpose and responsibilities.
- Input parameters.
- Return values.

For the academic project presentation, screenshots should be added to the repository demonstrating the following components:

- Public homepage.
- Authentication page.
- User dashboard.
- Financial transaction form.
- Transaction history and filtering.
- Administration panel.

Answers to the official assessment questions and a list of references actually used during development should be prepared separately.

## Technical Concepts and Review Questions

- What is a session, and why is `session_regenerate_id()` necessary?
- What is the difference between password hashing and encryption?
- Why are PDO and parameterized SQL queries used?
- Why are both client-side and server-side validation necessary?
- What is CSRF, and how is a CSRF token verified?
- How do foreign keys and database transactions maintain data integrity?
- Why is `SELECT FOR UPDATE` necessary when processing concurrent withdrawals?

## References

- [PHP Documentation](https://www.php.net/manual/en/)
- [PDO PostgreSQL Driver](https://www.php.net/manual/en/ref.pdo-pgsql.php)
- [PHP Password Hashing](https://www.php.net/manual/en/function.password-hash.php)
- [PostgreSQL Documentation](https://www.postgresql.org/docs/current/)
- [OWASP CSRF Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html)

---

**Educational project built with PHP and PostgreSQL to demonstrate backend development, relational database design, authentication, transaction processing, and web application security fundamentals.**