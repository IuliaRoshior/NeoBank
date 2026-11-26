<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
$user = require_login();
$accounts = user_accounts((int)$user['id']);
$totalCents = array_sum(array_column($accounts, 'balance_cents'));
$recent = db()->prepare(
    'SELECT t.id, t.operation_date, t.transaction_type, t.amount, t.description,
            s.account_number AS source_number, d.account_number AS target_number,
            s.user_id AS source_user, d.user_id AS target_user, c.name AS category
     FROM transactions t
     LEFT JOIN accounts s ON s.id = t.from_account_id
     LEFT JOIN accounts d ON d.id = t.to_account_id
     JOIN categories c ON c.id = t.category_id
     WHERE s.user_id = ? OR d.user_id = ?
     ORDER BY t.operation_date DESC, t.id DESC LIMIT 8'
);
$recent->execute([$user['id'], $user['id']]);
$transactions = $recent->fetchAll();
page_header('Личный кабинет', $user);
?>
<div class="page-heading"><div><div class="eyebrow">OVERVIEW</div><h1>Привет, <?= e($user['full_name']) ?></h1><p>Вот что происходит с твоими виртуальными счетами.</p></div><a class="button" href="/operation.php">+ Новая операция</a></div>
<div class="dashboard-grid">
  <section class="balance-panel">
    <span>Общий баланс</span><h2><?= e(show_money((int)$totalCents)) ?></h2>
    <p>Все активные и заблокированные счета · учебная валюта</p>
    <div class="balance-decoration"></div>
  </section>
  <section class="panel"><h2>Мои счета</h2>
    <?php if (!$accounts): ?><p>Пока нет открытых счетов.</p><?php endif; ?>
    <?php foreach ($accounts as $account): ?>
      <div class="account-row"><div><strong><?= e($account['account_number']) ?></strong><small><?= e($account['status']) ?> · <?= e($account['currency']) ?></small></div>
      <strong><?= e(show_money($account['balance_cents'])) ?></strong></div>
    <?php endforeach; ?>
  </section>
</div>
<section class="panel section"><div class="section-title"><h2>Последние операции</h2><a href="/history.php">Вся история →</a></div>
<div class="table-wrap"><table><thead><tr><th>Дата</th><th>Тип</th><th>Категория</th><th>Описание</th><th>Сумма</th></tr></thead><tbody>
<?php foreach ($transactions as $transaction):
    $outgoing = $transaction['source_user'] !== null && (int)$transaction['source_user'] === (int)$user['id'];
    $incoming = $transaction['target_user'] !== null && (int)$transaction['target_user'] === (int)$user['id'];
    $sign = $outgoing && !$incoming ? '−' : ($incoming && !$outgoing ? '+' : '↔');
?>
<tr><td><?= e($transaction['operation_date']) ?></td><td><?= e($transaction['transaction_type']) ?></td>
<td><?= e($transaction['category']) ?></td><td><?= e($transaction['description'] ?? '—') ?></td>
<td><strong><?= e($sign . ' ' . show_money(money_to_cents($transaction['amount']))) ?></strong></td></tr>
<?php endforeach; ?>
<?php if (!$transactions): ?><tr><td colspan="5">Операций пока нет.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php page_footer(); ?>
