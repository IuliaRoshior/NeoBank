<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
$user = require_login();
$filters = [
    'type' => trim((string)($_GET['type'] ?? '')),
    'date_from' => trim((string)($_GET['date_from'] ?? '')),
    'date_to' => trim((string)($_GET['date_to'] ?? '')),
    'min_amount' => trim((string)($_GET['min_amount'] ?? '')),
    'max_amount' => trim((string)($_GET['max_amount'] ?? '')),
    'search' => trim((string)($_GET['search'] ?? '')),
    'category_id' => trim((string)($_GET['category_id'] ?? '')),
];
$categories = db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$errors = [];
$conditions = ['(s.user_id = ? OR d.user_id = ?)'];
$params = [(int)$user['id'], (int)$user['id']];
if ($filters['type'] !== '') {
    if (!in_array($filters['type'], ['INCOME', 'EXPENSE', 'TRANSFER'], true)) {
        $errors[] = 'Неизвестный тип операции.';
    } else {
        $conditions[] = 't.transaction_type = ?';
        $params[] = $filters['type'];
    }
}
foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
    $input = $filters[$field];
    if ($input === '') continue;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input);
    if (!$date || $date->format('Y-m-d') !== $input) {
        $errors[] = 'Некорректная дата в фильтре.';
    } else {
        $conditions[] = 't.operation_date ' . $operator . ' ?';
        $params[] = $input;
    }
}
foreach (['min_amount' => '>=', 'max_amount' => '<='] as $field => $operator) {
    $input = $filters[$field];
    if ($input === '') continue;
    $cents = parse_money($input);
    if ($cents === null) {
        $errors[] = 'Сумма в фильтре должна быть больше нуля и иметь до 2 знаков после точки.';
    } else {
        $conditions[] = 't.amount ' . $operator . ' ?';
        $params[] = cents_to_decimal($cents);
    }
}
if ($filters['category_id'] !== '') {
    $knownCategoryIds = array_map('strval', array_column($categories, 'id'));
    if (!in_array($filters['category_id'], $knownCategoryIds, true)) {
        $errors[] = 'Неизвестная категория.';
    } else {
        $conditions[] = 't.category_id = ?';
        $params[] = (int)$filters['category_id'];
    }
}
if ($filters['search'] !== '') {
    if (text_length($filters['search']) > 100) {
        $errors[] = 'Поисковая строка слишком длинная.';
    } else {
        $conditions[] = 'COALESCE(t.description, \'\') ILIKE ?';
        $like = '%' . $filters['search'] . '%';
        $params[] = $like;
    }
}
$transactions = [];
if (!$errors) {
    $sql = 'SELECT t.operation_date, t.transaction_type, t.amount, t.description,
                   s.user_id AS source_user, d.user_id AS target_user,
                   s.account_number AS source_number, d.account_number AS target_number,
                   c.name AS category
            FROM transactions t
            LEFT JOIN accounts s ON s.id = t.from_account_id
            LEFT JOIN accounts d ON d.id = t.to_account_id
            JOIN categories c ON c.id = t.category_id
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY t.operation_date DESC, t.id DESC LIMIT 100';
    $query = db()->prepare($sql);
    $query->execute($params);
    $transactions = $query->fetchAll();
}
page_header('История операций', $user);
?>
<div class="page-heading"><div><div class="eyebrow">SEARCH & FILTERS</div><h1>История операций</h1><p>Находи свои операции по дате, типу, категории, сумме и описанию.</p></div></div>
<section class="panel section"><h2>Найти операцию</h2>
 <?php foreach ($errors as $error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endforeach; ?>
 <form action="/history.php" method="get" class="filter-form">
  <div class="form-grid">
   <label>Тип<select name="type"><option value="">Все</option>
     <?php foreach (['INCOME'=>'Пополнение','EXPENSE'=>'Расход','TRANSFER'=>'Перевод'] as $key=>$label): ?>
      <option value="<?= e($key) ?>" <?= $filters['type'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
     <?php endforeach; ?>
   </select></label>
   <label>С даты<input type="date" name="date_from" value="<?= e($filters['date_from']) ?>"></label>
   <label>По дату<input type="date" name="date_to" value="<?= e($filters['date_to']) ?>"></label>
   <label>Сумма от<input type="number" name="min_amount" min="0.01" step="0.01" value="<?= e($filters['min_amount']) ?>"></label>
   <label>Сумма до<input type="number" name="max_amount" min="0.01" step="0.01" value="<?= e($filters['max_amount']) ?>"></label>
   <label>Категория<select name="category_id">
     <option value="">Все категории</option>
     <?php foreach ($categories as $category): ?>
      <option value="<?= e($category['id']) ?>" <?= $filters['category_id'] === (string)$category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
     <?php endforeach; ?>
   </select></label>
   <label>Описание<input type="search" name="search" maxlength="100" value="<?= e($filters['search']) ?>"></label>
  </div>
  <div class="actions"><button class="button" type="submit">Найти</button><a class="button button-outline" href="/history.php">Сбросить</a></div>
 </form>
</section>
<section class="panel section"><h2>Результаты поиска · <?= count($transactions) ?></h2>
 <div class="table-wrap"><table><thead><tr><th>Дата</th><th>Тип</th><th>Источник</th><th>Получатель</th><th>Категория</th><th>Описание</th><th>Сумма</th></tr></thead><tbody>
 <?php foreach ($transactions as $t):
     $outgoing = $t['source_user'] !== null && (int)$t['source_user'] === (int)$user['id'];
     $incoming = $t['target_user'] !== null && (int)$t['target_user'] === (int)$user['id'];
     $sign = $outgoing && !$incoming ? '−' : ($incoming && !$outgoing ? '+' : '↔');
 ?>
 <tr><td><?= e($t['operation_date']) ?></td><td><?= e($t['transaction_type']) ?></td>
 <td><?= e($t['source_number'] ?? '—') ?></td><td><?= e($t['target_number'] ?? '—') ?></td>
 <td><?= e($t['category']) ?></td><td><?= e($t['description'] ?? '—') ?></td>
 <td><strong><?= e($sign . ' ' . show_money(money_to_cents($t['amount']))) ?></strong></td></tr>
 <?php endforeach; ?>
 <?php if (!$transactions): ?><tr><td colspan="7">Ничего не найдено.</td></tr><?php endif; ?>
 </tbody></table></div>
 <p class="helper">Показываются не более 100 последних подходящих операций.</p>
</section>
<?php page_footer(); ?>
