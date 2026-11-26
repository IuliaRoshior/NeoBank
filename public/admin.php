<?php
declare(strict_types=1);

/**
 * NeoBank — административная панель.
 *
 * Файл: public/admin.php
 *
 * Назначение:
 * Обработка административных действий и отображение
 * данных пользователей и категорий финансовых операций.
 *
 * Возможности администратора:
 * 1. Просмотр зарегистрированных пользователей.
 * 2. Создание учётных записей с ролью ADMIN.
 * 3. Просмотр категорий операций.
 * 4. Добавление категорий.
 * 5. Редактирование категорий.
 * 6. Удаление категорий.
 *
 * Безопасность:
 * - проверка роли ADMIN на сервере;
 * - проверка CSRF-токена;
 * - серверная валидация введённых данных;
 * - подготовленные SQL-запросы через PDO;
 * - хеширование паролей;
 * - экранирование выводимых значений;
 * - обработка исключений.
 */

// Подключение и инициализация приложения.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Проверка прав доступа.
 *
 * require_admin() разрешает доступ только пользователям
 * с ролью ADMIN. Если пользователь не авторизован
 * или не имеет необходимых прав, доступ отклоняется.
 *
 * При успешной проверке возвращаются данные
 * текущего администратора.
 */
$user = require_admin();

// Сообщение об ошибке административной операции.
$error = null;

/**
 * Обработка отправленных форм.
 *
 * Административные операции выполняются только
 * при получении HTTP-запроса методом POST.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Проверка CSRF-токена на стороне сервера.
    verify_post();

    /**
     * Определение выбранного действия.
     *
     * Скрытое поле action передаётся из HTML-формы.
     * По его значению PHP выбирает нужную операцию.
     */
    $action = (string)($_POST['action'] ?? '');

    try {

        /**
         * Создание нового администратора.
         *
         * Проверяются имя, email и длина пароля.
         * После успешной проверки пароль хешируется,
         * а новая запись добавляется в таблицу users.
         */
        if ($action === 'create_admin') {

            // Получение и нормализация данных формы.
            $name = trim((string)($_POST['full_name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');

            // Серверная валидация введённых данных.
            if (
                $name === '' ||
                text_length($name) > 100 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                text_length($email) > 254 ||
                strlen($password) < 10 ||
                strlen($password) > 128
            ) {
                throw new DomainException(
                    'Заполните имя, корректный email и пароль длиной 10–128 символов.'
                );
            }

            /**
             * Подготовка SQL-запроса INSERT.
             *
             * Знаки ? являются позиционными параметрами.
             * Реальные значения передаются через execute(),
             * отдельно от текста SQL-запроса.
             */
            $stmt = db()->prepare(
                'INSERT INTO users
                 (full_name, email, password_hash, role)
                 VALUES (?, ?, ?, ?)'
            );

            // Сохранение администратора в PostgreSQL.
            $stmt->execute([
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                'ADMIN'
            ]);

            // Уведомление об успешном создании.
            flash('Новая учётная запись администратора создана.');

        /**
         * Добавление категории финансовых операций.
         *
         * Категория содержит название и необязательное
         * описание. Данные сохраняются в categories.
         */
        } elseif ($action === 'add_category') {

            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));

            // Проверка допустимой длины значений.
            if (
                $name === '' ||
                text_length($name) > 60 ||
                text_length($description) > 255
            ) {
                throw new DomainException(
                    'Название категории обязательно (до 60 символов), описание — до 255.'
                );
            }

            // Подготовка запроса на добавление категории.
            $stmt = db()->prepare(
                'INSERT INTO categories (name, description)
                 VALUES (?, ?)'
            );

            // Пустое описание сохраняется как SQL NULL.
            $stmt->execute([
                $name,
                $description === '' ? null : $description
            ]);

            flash('Категория добавлена.');

        /**
         * Редактирование существующей категории.
         *
         * Категория определяется по первичному ключу id.
         * Изменяются название и описание.
         */
        } elseif ($action === 'edit_category') {

            // Проверка идентификатора как целого числа.
            $id = filter_var(
                $_POST['category_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));

            // Серверная проверка идентификатора и полей.
            if (
                $id === false ||
                $id <= 0 ||
                $name === '' ||
                text_length($name) > 60 ||
                text_length($description) > 255
            ) {
                throw new DomainException(
                    'Некорректные данные категории.'
                );
            }

            // UPDATE изменяет запись с указанным id.
            $stmt = db()->prepare(
                'UPDATE categories
                 SET name = ?, description = ?
                 WHERE id = ?'
            );

            $stmt->execute([
                $name,
                $description === '' ? null : $description,
                $id
            ]);

            flash('Категория изменена.');

        /**
         * Удаление категории.
         *
         * Перед удалением проверяется идентификатор.
         * PostgreSQL не разрешит удалить категорию,
         * используемую финансовыми операциями,
         * поскольку действует ограничение внешнего ключа.
         */
        } elseif ($action === 'delete_category') {

            $id = filter_var(
                $_POST['category_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($id === false || $id <= 0) {
                throw new DomainException(
                    'Некорректный идентификатор категории.'
                );
            }

            // DELETE удаляет категорию по первичному ключу.
            $stmt = db()->prepare(
                'DELETE FROM categories WHERE id = ?'
            );

            $stmt->execute([$id]);

            flash('Категория удалена.');

        } else {

            // Защита от неподдерживаемых действий.
            throw new DomainException(
                'Неизвестное действие администратора.'
            );
        }

        /**
         * Перенаправление после успешного POST-запроса.
         *
         * Позволяет обновить административную страницу
         * без повторной отправки формы.
         */
        redirect('/admin.php');

    /**
     * Обработка ошибок пользовательских данных.
     *
     * DomainException возникает, когда серверная
     * проверка обнаруживает некорректные значения.
     */
    } catch (DomainException $exception) {

        $error = $exception->getMessage();

    /**
     * Обработка ошибок PostgreSQL и PDO.
     *
     * Техническая ошибка записывается в журнал сервера.
     * Пользователю выводится понятное сообщение.
     *
     * SQLSTATE:
     * 23505 — нарушение UNIQUE;
     * 23503 — нарушение FOREIGN KEY.
     */
    } catch (PDOException $exception) {

        error_log($exception->getMessage());

        $error = match ($exception->getCode()) {
            '23505' =>
                'Такой email или название категории уже существует.',

            '23503' =>
                'Нельзя удалить категорию: её используют финансовые операции.',

            default =>
                'Не удалось выполнить действие. Проверьте данные и повторите попытку.',
        };
    }
}

/**
 * Получение пользователей из PostgreSQL.
 *
 * SELECT возвращает зарегистрированных пользователей,
 * включая их идентификаторы, имена, email и роли.
 *
 * fetchAll() получает все строки результата.
 */
$users = db()->query(
    'SELECT id, full_name, email, role, created_at
     FROM users ORDER BY id'
)->fetchAll();

/**
 * Получение списка категорий.
 *
 * Категории выводятся в административной панели
 * и используются в формах редактирования.
 */
$categories = db()->query(
    'SELECT id, name, description
     FROM categories ORDER BY id'
)->fetchAll();

// Формирование общей верхней части HTML-страницы.
page_header('Администратор', $user);
?>

<!-- Заголовок административной панели. -->
<div class="page-heading">
 <div>
  <div class="eyebrow">ADMIN CONSOLE</div>
  <h1>Панель администратора</h1>
  <p>Управление учётными записями администраторов и категориями NeoBank.</p>
 </div>
</div>

<!-- Вывод серверного сообщения об ошибке. -->
<?php if ($error): ?>
 <p class="error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<div class="dashboard-grid align-start">

 <!-- Форма создания нового администратора. -->
 <section class="panel">
  <h2>Создать администратора</h2>

  <form method="post" action="/admin.php">
   <?= csrf_field() ?>
   <input type="hidden" name="action" value="create_admin">

   <label>Имя
    <input type="text" name="full_name" maxlength="100" required>
   </label>

   <label>Email
    <input type="email" name="email" maxlength="254" required>
   </label>

   <label>Пароль
    <input type="password" name="password"
           minlength="10" maxlength="128" required>
   </label>

   <button class="button" type="submit">Создать ADMIN</button>
  </form>
 </section>

 <!-- Форма добавления категории. -->
 <section class="panel">
  <h2>Добавить категорию</h2>

  <form method="post" action="/admin.php">
   <?= csrf_field() ?>
   <input type="hidden" name="action" value="add_category">

   <label>Название
    <input type="text" name="name" maxlength="60" required>
   </label>

   <label>Описание
    <input type="text" name="description" maxlength="255">
   </label>

   <button class="button" type="submit">Добавить</button>
  </form>
 </section>

</div>

<!-- Таблица зарегистрированных пользователей. -->
<section class="panel section">
 <h2>Пользователи · <?= count($users) ?></h2>

 <div class="table-wrap">
  <table>
   <thead>
    <tr>
     <th>ID</th>
     <th>Имя</th>
     <th>Email</th>
     <th>Роль</th>
     <th>Создан</th>
    </tr>
   </thead>
   <tbody>

   <?php foreach ($users as $record): ?>
    <tr>
     <td><?= (int)$record['id'] ?></td>
     <td><?= e($record['full_name']) ?></td>
     <td><?= e($record['email']) ?></td>
     <td>
      <span class="tag"><?= e($record['role']) ?></span>
     </td>
     <td><?= e($record['created_at']) ?></td>
    </tr>
   <?php endforeach; ?>

   </tbody>
  </table>
 </div>
</section>

<!-- Список категорий с формами изменения и удаления. -->
<section class="panel section">
 <h2>Категории · <?= count($categories) ?></h2>

 <p class="helper">
  Каждую категорию можно изменить. Удаление категории
  с существующими транзакциями ограничено внешним
  ключом PostgreSQL.
 </p>

 <div class="admin-categories">

 <?php foreach ($categories as $category): ?>
  <div class="admin-category">

   <!-- Изменение существующей категории. -->
   <form method="post" action="/admin.php"
         class="edit-category-form">

    <?= csrf_field() ?>

    <input type="hidden" name="action" value="edit_category">
    <input type="hidden" name="category_id"
           value="<?= (int)$category['id'] ?>">

    <label>Название
     <input type="text" name="name" maxlength="60"
            required value="<?= e($category['name']) ?>">
    </label>

    <label>Описание
     <input type="text" name="description" maxlength="255"
            value="<?= e($category['description']) ?>">
    </label>

    <button class="button button-small" type="submit">
     Сохранить
    </button>
   </form>

   <!-- Удаление категории по её идентификатору. -->
   <form method="post" action="/admin.php"
         onsubmit="return confirm('Удалить эту категорию?');">

    <?= csrf_field() ?>

    <input type="hidden" name="action" value="delete_category">
    <input type="hidden" name="category_id"
           value="<?= (int)$category['id'] ?>">

    <button class="button button-danger button-small"
            type="submit">Удалить</button>
   </form>

  </div>
 <?php endforeach; ?>

 </div>
</section>

<?php
// Вывод общей нижней части HTML-страницы.
page_footer();
?>
