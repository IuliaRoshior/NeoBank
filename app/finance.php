<?php
declare(strict_types=1);

/**
 * Валидирует денежную сумму и переводит в целое число банов.
 * Поддерживается до 12 цифр до точки и до двух после неё.
 *
 * @param string $input Десятичная сумма с точкой.
 * @return int|null Количество банов или null при некорректном вводе.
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
 * Преобразует decimal из PostgreSQL в целое число банов.
 *
 * @param string $amount Значение NUMERIC, возможно отрицательное.
 * @return int Сумма в банах.
 */
function money_to_cents(string $amount): int
{
    if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/D', $amount, $parts)) {
        throw new InvalidArgumentException('Некорректное значение денег в базе данных.');
    }
    $whole = (int)$parts[2];
    $fraction = (int)str_pad($parts[3] ?? '', 2, '0');
    $value = $whole * 100 + $fraction;
    return ($parts[1] === '-') ? -$value : $value;
}

/**
 * Форматирует целое число банов в десятичную строку для PostgreSQL.
 *
 * @param int $cents Неотрицательная сумма в банах.
 * @return string Денежная сумма, например 123.45.
 */
function cents_to_decimal(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Форматирует число для интерфейса (без преобразования через float).
 *
 * @param int $cents Сумма в банах.
 * @return string Представление суммы в MDL.
 */
function show_money(int $cents): string
{
    $sign = $cents < 0 ? '−' : '';
    $absolute = abs($cents);
    return $sign . number_format(intdiv($absolute, 100), 0, ',', ' ') . ','
        . str_pad((string)($absolute % 100), 2, '0', STR_PAD_LEFT) . ' MDL';
}

/**
 * Рассчитывает остаток счёта из истории движений денег.
 * Для расходных операций вызывающая функция должна заранее
 * заблокировать строку accounts через SELECT FOR UPDATE.
 *
 * @param PDO $pdo Активное подключение PostgreSQL.
 * @param int $accountId Идентификатор счёта.
 * @return int Баланс в банах.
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
 * Возвращает банковские счета пользователя вместе с балансами.
 *
 * @param int $userId Идентификатор владельца.
 * @return array<int,array<string,mixed>> Счета с добавленным balance_cents.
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
 * Создаёт демонстрационную финансовую операцию с проверкой баланса.
 * Сначала блокируются все затрагиваемые счета, затем проверяется
 * доступ и остаток, и только после этого вставляется операция.
 *
 * @param int $userId Автор операции.
 * @param array<string,string> $fields Проверенные параметры формы.
 * @return void
 * @throws DomainException При нарушении правил операции.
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
        throw new DomainException('Проверьте тип операции, счёт, категорию и сумму.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $fields['operation_date']);
    if (!$date || $date->format('Y-m-d') !== $fields['operation_date']) {
        throw new DomainException('Укажите корректную дату операции.');
    }
    if ($date > new DateTimeImmutable('today')) {
        throw new DomainException('Дата операции не может быть в будущем.');
    }
    $description = trim($fields['description']);
    if (text_length($description) > 255) {
        throw new DomainException('Описание должно содержать не более 255 символов.');
    }
    if ($fields['confirmed'] !== '1') {
        throw new DomainException('Необходимо подтвердить операцию.');
    }

    try {
        $pdo->beginTransaction();
        // Данные получателя разыскиваются до блокировок; затем перечитываются под FOR UPDATE.
        $recipientId = null;
        if ($type === 'TRANSFER') {
            $recipientNumber = trim($fields['recipient_number']);
            $findRecipient = $pdo->prepare('SELECT id FROM accounts WHERE account_number = ?');
            $findRecipient->execute([$recipientNumber]);
            $recipientId = $findRecipient->fetchColumn();
            if ($recipientId === false || (int)$recipientId === (int)$ownId) {
                throw new DomainException('Укажите существующий счёт другого получателя.');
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
            throw new DomainException('Этот счёт вам не принадлежит.');
        }
        foreach ($lockIds as $id) {
            if (!isset($locked[$id]) || $locked[$id]['status'] !== 'ACTIVE') {
                throw new DomainException('Для операции все счета должны быть активны.');
            }
        }
        $category = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
        $category->execute([$categoryId]);
        if (!$category->fetchColumn()) {
            throw new DomainException('Выберите существующую категорию.');
        }

        if ($type !== 'INCOME' && account_balance($pdo, (int)$ownId) < $amount) {
            throw new DomainException('Недостаточно средств на счёте.');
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
