<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
$user = require_login();
$accounts = user_accounts((int)$user['id']);
$categories = db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$error = null;
$old = [
    'transaction_type' => 'EXPENSE', 'account_id' => '', 'recipient_number' => '',
    'category_id' => '', 'amount' => '', 'operation_date' => date('Y-m-d'),
    'description' => '', 'confirmed' => '',
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_post();
    foreach (array_keys($old) as $name) {
        $old[$name] = is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    }
    try {
        create_transaction((int)$user['id'], $old);
        flash('Операция успешно сохранена.');
        redirect('/dashboard.php');
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        $error = 'Не удалось сохранить операцию. Повторите попытку.';
    }
}
page_header('Новая операция', $user);
?>
<div class="page-heading"><div><div class="eyebrow">NEW TRANSACTION</div><h1>Новая операция</h1><p>Вводи только учебные суммы. Все поля проверяются в браузере и на сервере.</p></div></div>
<div class="form-panel panel">
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="/operation.php" data-transaction-form>
 <?= csrf_field() ?>
 <div class="form-grid">
  <label>Тип операции
   <select name="transaction_type" required data-type-select>
    <?php foreach (['INCOME'=>'Пополнение', 'EXPENSE'=>'Расход', 'TRANSFER'=>'Перевод'] as $value=>$label): ?>
    <option value="<?= e($value) ?>" <?= $old['transaction_type'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
   </select>
  </label>
  <label>Мой счёт
   <select name="account_id" required>
    <option value="">Выбери счёт</option>
    <?php foreach ($accounts as $account): if ($account['status'] !== 'ACTIVE') continue; ?>
    <option value="<?= (int)$account['id'] ?>" <?= $old['account_id'] === (string)$account['id'] ? 'selected' : '' ?>><?= e($account['account_number']) ?> (<?= e(show_money($account['balance_cents'])) ?>)</option>
    <?php endforeach; ?>
   </select>
  </label>
  <label class="recipient-field">Номер счёта получателя (только для перевода)
   <input type="text" name="recipient_number" maxlength="24" placeholder="NB-MDL-1003" value="<?= e($old['recipient_number']) ?>" data-recipient>
  </label>
  <label>Категория
   <select name="category_id" required><option value="">Выбери категорию</option>
   <?php foreach ($categories as $category): ?>
    <option value="<?= (int)$category['id'] ?>" <?= $old['category_id'] === (string)$category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
   <?php endforeach; ?>
   </select>
  </label>
  <label>Сумма (MDL)
   <input type="number" name="amount" min="0.01" max="999999999999.99" step="0.01" required value="<?= e($old['amount']) ?>" placeholder="250.00">
  </label>
  <label>Дата
   <input type="date" name="operation_date" max="<?= e(date('Y-m-d')) ?>" required value="<?= e($old['operation_date']) ?>">
  </label>
 </div>
 <label>Описание (необязательно)
  <textarea name="description" maxlength="255" rows="3" placeholder="Например, оплата продуктов"><?= e($old['description']) ?></textarea>
 </label>
 <label class="check-row"><input type="checkbox" name="confirmed" value="1" required <?= $old['confirmed'] === '1' ? 'checked' : '' ?>>Подтверждаю выполнение виртуальной операции.</label>
 <button type="submit" class="button">Сохранить операцию</button>
</form>
</div>
<?php page_footer(); ?>
