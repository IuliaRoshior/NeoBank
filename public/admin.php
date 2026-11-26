<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
$user = require_admin();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_post();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'create_admin') {
            $name = trim((string)($_POST['full_name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            if ($name === '' || text_length($name) > 100
                || !filter_var($email, FILTER_VALIDATE_EMAIL) || text_length($email) > 254
                || strlen($password) < 10 || strlen($password) > 128) {
                throw new DomainException('Заполните имя, корректный email и пароль длиной 10–128 символов.');
            }
            $stmt = db()->prepare('INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'ADMIN']);
            flash('Новая учётная запись администратора создана.');
        } elseif ($action === 'add_category') {
            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            if ($name === '' || text_length($name) > 60 || text_length($description) > 255) {
                throw new DomainException('Название категории обязательно (до 60 символов), описание — до 255.');
            }
            $stmt = db()->prepare('INSERT INTO categories (name, description) VALUES (?, ?)');
            $stmt->execute([$name, $description === '' ? null : $description]);
            flash('Категория добавлена.');
        } elseif ($action === 'edit_category') {
            $id = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            if ($id === false || $id <= 0 || $name === '' || text_length($name) > 60 || text_length($description) > 255) {
                throw new DomainException('Некорректные данные категории.');
            }
            $stmt = db()->prepare('UPDATE categories SET name = ?, description = ? WHERE id = ?');
            $stmt->execute([$name, $description === '' ? null : $description, $id]);
            flash('Категория изменена.');
        } elseif ($action === 'delete_category') {
            $id = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0) {
                throw new DomainException('Некорректный идентификатор категории.');
            }
            $stmt = db()->prepare('DELETE FROM categories WHERE id = ?');
            $stmt->execute([$id]);
            flash('Категория удалена.');
        } else {
            throw new DomainException('Неизвестное действие администратора.');
        }
        redirect('/admin.php');
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        $error = match ($exception->getCode()) {
            '23505' => 'Такой email или название категории уже существует.',
            '23503' => 'Нельзя удалить категорию: её используют финансовые операции.',
            default => 'Не удалось выполнить действие. Проверьте данные и повторите попытку.',
        };
    }
}
$users = db()->query('SELECT id, full_name, email, role, created_at FROM users ORDER BY id')->fetchAll();
$categories = db()->query('SELECT id, name, description FROM categories ORDER BY id')->fetchAll();
page_header('Администратор', $user);
?>
<div class="page-heading"><div><div class="eyebrow">ADMIN CONSOLE</div><h1>Панель администратора</h1><p>Управление учётными записями администраторов и категориями NeoBank.</p></div></div>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<div class="dashboard-grid align-start">
 <section class="panel"><h2>Создать администратора</h2>
  <form method="post" action="/admin.php">
   <?= csrf_field() ?><input type="hidden" name="action" value="create_admin">
   <label>Имя<input type="text" name="full_name" maxlength="100" required></label>
   <label>Email<input type="email" name="email" maxlength="254" required></label>
   <label>Пароль<input type="password" name="password" minlength="10" maxlength="128" required></label>
   <button class="button" type="submit">Создать ADMIN</button>
  </form>
 </section>
 <section class="panel"><h2>Добавить категорию</h2>
  <form method="post" action="/admin.php">
   <?= csrf_field() ?><input type="hidden" name="action" value="add_category">
   <label>Название<input type="text" name="name" maxlength="60" required></label>
   <label>Описание<input type="text" name="description" maxlength="255"></label>
   <button class="button" type="submit">Добавить</button>
  </form>
 </section>
</div>
<section class="panel section"><h2>Пользователи · <?= count($users) ?></h2>
<div class="table-wrap"><table><thead><tr><th>ID</th><th>Имя</th><th>Email</th><th>Роль</th><th>Создан</th></tr></thead><tbody>
<?php foreach ($users as $record): ?>
<tr><td><?= (int)$record['id'] ?></td><td><?= e($record['full_name']) ?></td><td><?= e($record['email']) ?></td><td><span class="tag"><?= e($record['role']) ?></span></td><td><?= e($record['created_at']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></section>
<section class="panel section"><h2>Категории · <?= count($categories) ?></h2>
<p class="helper">Каждую категорию можно изменить. Удаление категории с существующими транзакциями ограничено внешним ключом PostgreSQL.</p>
<div class="admin-categories">
<?php foreach ($categories as $category): ?>
 <div class="admin-category">
  <form method="post" action="/admin.php" class="edit-category-form">
   <?= csrf_field() ?>
   <input type="hidden" name="action" value="edit_category">
   <input type="hidden" name="category_id" value="<?= (int)$category['id'] ?>">
   <label>Название<input type="text" name="name" maxlength="60" required value="<?= e($category['name']) ?>"></label>
   <label>Описание<input type="text" name="description" maxlength="255" value="<?= e($category['description']) ?>"></label>
   <button class="button button-small" type="submit">Сохранить</button>
  </form>
  <form method="post" action="/admin.php" onsubmit="return confirm('Удалить эту категорию?');">
   <?= csrf_field() ?><input type="hidden" name="action" value="delete_category">
   <input type="hidden" name="category_id" value="<?= (int)$category['id'] ?>">
   <button class="button button-danger button-small" type="submit">Удалить</button>
  </form>
 </div>
<?php endforeach; ?>
</div></section>
<?php page_footer(); ?>
