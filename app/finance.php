<?php
declare(strict_types=1);

/**
 * Validates a monetary amount and converts it to an integer number of bani.
 * Supports up to 12 digits before the decimal point and two after it.
 *
 * @param string $input Decimal amount with a decimal point.
 * @return int|null Amount in bani or null if the input is invalid.
 */
function parse_money(string $input): ?int
{
    $input = trim($input);
    if (!preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/D', $input)) {
        return null;
    }
    [$whole, $fraction] = array_pad(explode('.', $input, 2), 2, '');
    $cents = ((int)$whole) * 100 + (int)str_pad($fraction, 2, '0');
    return $cents > 0 ? $cents : null;
}

/**
 * Converts a decimal value from PostgreSQL to an integer number of bani.
 *
 * @param string $amount NUMERIC value, which may be negative.
 * @return int Amount in bani.
 */
function money_to_cents(string $amount): int
{
    if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/D', $amount, $parts)) {
        throw new InvalidArgumentException('Invalid monetary value in the database.');
    }
    $whole = (int)$parts[2];
    $fraction = (int)str_pad($parts[3] ?? '', 2, '0');
    $value = $whole * 100 + $fraction;
    return ($parts[1] === '-') ? -$value : $value;
}

/**
 * Formats an integer number of bani as a decimal string for PostgreSQL.
 *
 * @param int $cents Non-negative amount in bani.
 * @return string Monetary amount, for example 123.45.
 */
function cents_to_decimal(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Formats a number for the user interface without explicitly converting it to float.
 *
 * @param int $cents Amount in bani.
 * @return string Formatted monetary amount in MDL.
 */
function show_money(int $cents): string
{
    $sign = $cents < 0 ? '−' : '';
    $absolute = abs($cents);
    return $sign . number_format(intdiv($absolute, 100), 0, ',', ' ') . ','
        . str_pad((string)($absolute % 100), 2, '0', STR_PAD_LEFT) . ' MDL';
}

/**
 * Calculates the account balance from its transaction history.
 * For outgoing transactions, the calling function must first
 * lock the accounts row using SELECT FOR UPDATE.
 *
 * @param PDO $pdo Active PostgreSQL connection.
 * @param int $accountId Account identifier.
 * @return int Balance in bani.
 */
function account_balance(PDO $pdo, int $accountId): int
{
    $statement = $pdo->prepare(
        'SELECT COALESCE(SUM(CASE WHEN to_account_id = ? THEN amount ELSE 0 END), 0)
              - COALESCE(SUM(CASE WHEN from_account_id = ? THEN amount ELSE 0 END), 0) AS balance
         FROM transactions WHERE from_account_id = ? OR to_account_id = ?'
    );
    $statement->execute([$accountId, $accountId, $accountId, $accountId]);
    return money_to_cents((string)$statement->fetchColumn());
}

/**
 * Returns the user's bank accounts together with their balances.
 *
 * @param int $userId Account owner identifier.
 * @return array<int,array<string,mixed>> Accounts with the added balance_cents field.
 */
function user_accounts(int $userId): array
{
    $pdo = db();
    $statement = $pdo->prepare('SELECT id, account_number, status, currency FROM accounts WHERE user_id = ? ORDER BY id');
    $statement->execute([$userId]);
    $accounts = $statement->fetchAll();
    foreach ($accounts as &$account) {
        $account['balance_cents'] = account_balance($pdo, (int)$account['id']);
    }
    unset($account);
    return $accounts;
}

/**
 * Creates a simulated financial transaction with balance verification.
 * First, all affected accounts are locked, then access rights
 * and available funds are checked before the transaction is inserted.
 *
 * @param int $userId Identifier of the user initiating the transaction.
 * @param array<string,string> $fields Validated form parameters.
 * @return void
 * @throws DomainException If transaction rules are violated.
 */
function create_transaction(int $userId, array $fields): void
{
    $pdo = db();
    $type = $fields['transaction_type'];
    $ownId = filter_var($fields['account_id'], FILTER_VALIDATE_INT);
    $categoryId = filter_var($fields['category_id'], FILTER_VALIDATE_INT);
    $amount = parse_money($fields['amount']);
    if (!in_array($type, ['INCOME', 'EXPENSE', 'TRANSFER'], true)
        || $ownId === false || $ownId <= 0
        || $categoryId === false || $categoryId <= 0 || $amount === null) {
        throw new DomainException('Please check the transaction type, account, category and amount.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $fields['operation_date']);
    if (!$date || $date->format('Y-m-d') !== $fields['operation_date']) {
        throw new DomainException('Please enter a valid transaction date.');
    }
    if ($date > new DateTimeImmutable('today')) {
        throw new DomainException('The transaction date cannot be in the future.');
    }
    $description = trim($fields['description']);
    if (text_length($description) > 255) {
        throw new DomainException('The description must not exceed 255 characters.');
    }
    if ($fields['confirmed'] !== '1') {
        throw new DomainException('You must confirm the transaction.');
    }

    try {
        $pdo->beginTransaction();
        // Recipient data is retrieved before locking and then re-read under FOR UPDATE.
        $recipientId = null;
        if ($type === 'TRANSFER') {
            $recipientNumber = trim($fields['recipient_number']);
            $findRecipient = $pdo->prepare('SELECT id FROM accounts WHERE account_number = ?');
            $findRecipient->execute([$recipientNumber]);
            $recipientId = $findRecipient->fetchColumn();
            if ($recipientId === false || (int)$recipientId === (int)$ownId) {
                throw new DomainException('Please specify an existing recipient account different from the source account.');
            }
        }

        $lockIds = [(int)$ownId];
        if ($recipientId !== null) {
            $lockIds[] = (int)$recipientId;
        }
        sort($lockIds, SORT_NUMERIC);
        $placeholders = implode(', ', array_fill(0, count($lockIds), '?'));
        $locking = $pdo->prepare(
            'SELECT id, user_id, status FROM accounts WHERE id IN (' . $placeholders . ') ORDER BY id FOR UPDATE'
        );
        $locking->execute($lockIds);
        $locked = [];
        foreach ($locking->fetchAll() as $row) {
            $locked[(int)$row['id']] = $row;
        }
        if (!isset($locked[(int)$ownId]) || (int)$locked[(int)$ownId]['user_id'] !== $userId) {
            throw new DomainException('This account does not belong to you.');
        }
        foreach ($lockIds as $id) {
            if (!isset($locked[$id]) || $locked[$id]['status'] !== 'ACTIVE') {
                throw new DomainException('All accounts involved in the transaction must be active.');
            }
        }
        $category = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
        $category->execute([$categoryId]);
        if (!$category->fetchColumn()) {
            throw new DomainException('Please select an existing category.');
        }

        if ($type !== 'INCOME' && account_balance($pdo, (int)$ownId) < $amount) {
            throw new DomainException('Insufficient funds in the account.');
        }
        $from = $type === 'INCOME' ? null : (int)$ownId;
        $to = $type === 'EXPENSE' ? null : ($type === 'TRANSFER' ? (int)$recipientId : (int)$ownId);
        $insert = $pdo->prepare(
            'INSERT INTO transactions
              (transaction_type, from_account_id, to_account_id, category_id, amount, operation_date, description)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            $type, $from, $to, $categoryId, cents_to_decimal($amount),
            $date->format('Y-m-d'), $description === '' ? null : $description,
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}