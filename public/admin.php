<?php
declare(strict_types=1);

/**
 * NeoBank — administration panel.
 *
 * File: public/admin.php
 *
 * Purpose:
 * Handles administrative actions and displays
 * user data and financial transaction categories.
 *
 * Administrator capabilities:
 * 1. View registered users.
 * 2. Create accounts with the ADMIN role.
 * 3. View transaction categories.
 * 4. Add categories.
 * 5. Edit categories.
 * 6. Delete categories.
 *
 * Security:
 * - server-side ADMIN role verification;
 * - CSRF token verification;
 * - server-side input validation;
 * - prepared SQL statements using PDO;
 * - password hashing;
 * - escaping output values;
 * - exception handling.
 */

// Include and initialize the application.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Verify access permissions.
 *
 * require_admin() grants access only to users
 * with the ADMIN role. If the user is not authenticated
 * or lacks the required permissions, access is denied.
 *
 * If verification succeeds, the function returns
 * the current administrator's data.
 */
$user = require_admin();

// Error message for an administrative operation.
$error = null;

/**
 * Process submitted forms.
 *
 * Administrative operations are performed only
 * when an HTTP POST request is received.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify the CSRF token on the server side.
    verify_post();

    /**
     * Determine the selected action.
     *
     * The hidden action field is submitted by the HTML form.
     * PHP selects the appropriate operation based on its value.
     */
    $action = (string)($_POST['action'] ?? '');

    try {

        /**
         * Create a new administrator.
         *
         * The name, email address and password length are validated.
         * After successful validation, the password is hashed,
         * and a new record is inserted into the users table.
         */
        if ($action === 'create_admin') {

            // Retrieve and normalize form data.
            $name = trim((string)($_POST['full_name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');

            // Perform server-side input validation.
            if (
                $name === '' ||
                text_length($name) > 100 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                text_length($email) > 254 ||
                strlen($password) < 10 ||
                strlen($password) > 128
            ) {
                throw new DomainException(
                    'Enter a name, a valid email address and a password of 10–128 characters.'
                );
            }

            /**
             * Prepare the SQL INSERT statement.
             *
             * Question marks (?) are positional parameters.
             * Actual values are passed through execute(),
             * separately from the SQL statement text.
             */
            $stmt = db()->prepare(
                'INSERT INTO users
                 (full_name, email, password_hash, role)
                 VALUES (?, ?, ?, ?)'
            );

            // Save the administrator in PostgreSQL.
            $stmt->execute([
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                'ADMIN'
            ]);

            // Notify the user of successful account creation.
            flash('A new administrator account has been created.');

        /**
         * Add a financial transaction category.
         *
         * A category contains a name and an optional
         * description. The data is stored in categories.
         */
        } elseif ($action === 'add_category') {

            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));

            // Validate the permitted lengths of the values.
            if (
                $name === '' ||
                text_length($name) > 60 ||
                text_length($description) > 255
            ) {
                throw new DomainException(
                    'The category name is required (up to 60 characters); the description may contain up to 255 characters.'
                );
            }

            // Prepare the statement to add a category.
            $stmt = db()->prepare(
                'INSERT INTO categories (name, description)
                 VALUES (?, ?)'
            );

            // An empty description is stored as SQL NULL.
            $stmt->execute([
                $name,
                $description === '' ? null : $description
            ]);

            flash('Category added.');

        /**
         * Edit an existing category.
         *
         * The category is identified by its primary key, id.
         * The name and description are updated.
         */
        } elseif ($action === 'edit_category') {

            // Validate the identifier as an integer.
            $id = filter_var(
                $_POST['category_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));

            // Perform server-side validation of the identifier and fields.
            if (
                $id === false ||
                $id <= 0 ||
                $name === '' ||
                text_length($name) > 60 ||
                text_length($description) > 255
            ) {
                throw new DomainException(
                    'Invalid category data.'
                );
            }

            // UPDATE modifies the record with the specified id.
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

            flash('Category updated.');

        /**
         * Delete a category.
         *
         * The identifier is validated before deletion.
         * PostgreSQL prevents deletion of a category
         * used by financial transactions
         * because of the foreign key constraint.
         */
        } elseif ($action === 'delete_category') {

            $id = filter_var(
                $_POST['category_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($id === false || $id <= 0) {
                throw new DomainException(
                    'Invalid category identifier.'
                );
            }

            // DELETE removes the category by its primary key.
            $stmt = db()->prepare(
                'DELETE FROM categories WHERE id = ?'
            );

            $stmt->execute([$id]);

            flash('Category deleted.');

        } else {

            // Prevent unsupported actions.
            throw new DomainException(
                'Unknown administrator action.'
            );
        }

        /**
         * Redirect after a successful POST request.
         *
         * Allows the administration page to be refreshed
         * without resubmitting the form.
         */
        redirect('/admin.php');

    /**
     * Handle invalid user input.
     *
     * DomainException is thrown when server-side
     * validation detects invalid values.
     */
    } catch (DomainException $exception) {

        $error = $exception->getMessage();

    /**
     * Handle PostgreSQL and PDO errors.
     *
     * The technical error is written to the server log.
     * A user-friendly message is displayed.
     *
     * SQLSTATE:
     * 23505 — UNIQUE constraint violation;
     * 23503 — FOREIGN KEY constraint violation.
     */
    } catch (PDOException $exception) {

        error_log($exception->getMessage());

        $error = match ($exception->getCode()) {
            '23505' =>
                'This email address or category name already exists.',

            '23503' =>
                'This category cannot be deleted because it is used by financial transactions.',

            default =>
                'The action could not be completed. Check the data and try again.',
        };
    }
}

/**
 * Retrieve users from PostgreSQL.
 *
 * SELECT returns registered users,
 * including their identifiers, names, email addresses and roles.
 *
 * fetchAll() retrieves all rows from the result set.
 */
$users = db()->query(
    'SELECT id, full_name, email, role, created_at
     FROM users ORDER BY id'
)->fetchAll();

/**
 * Retrieve the list of categories.
 *
 * Categories are displayed in the administration panel
 * and used in the editing forms.
 */
$categories = db()->query(
    'SELECT id, name, description
     FROM categories ORDER BY id'
)->fetchAll();

// Generate the common HTML page header.
page_header('Administrator', $user);
?>

<!-- Administration panel heading. -->
<div class="page-heading">
 <div>
  <div class="eyebrow">ADMIN CONSOLE</div>
  <h1>Administration Panel</h1>
  <p>Manage administrator accounts and NeoBank categories.</p>
 </div>
</div>

<!-- Display the server-side error message. -->
<?php if ($error): ?>
 <p class="error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<div class="dashboard-grid align-start">

 <!-- Form for creating a new administrator. -->
 <section class="panel">
  <h2>Create Administrator</h2>

  <form method="post" action="/admin.php">
   <?= csrf_field() ?>
   <input type="hidden" name="action" value="create_admin">

   <label>Name
    <input type="text" name="full_name" maxlength="100" required>
   </label>

   <label>Email
    <input type="email" name="email" maxlength="254" required>
   </label>

   <label>Password
    <input type="password" name="password"
           minlength="10" maxlength="128" required>
   </label>

   <button class="button" type="submit">Create Administrator</button>
  </form>
 </section>

 <!-- Form for adding a category. -->
 <section class="panel">
  <h2>Add Category</h2>

  <form method="post" action="/admin.php">
   <?= csrf_field() ?>
   <input type="hidden" name="action" value="add_category">

   <label>Name
    <input type="text" name="name" maxlength="60" required>
   </label>

   <label>Description
    <input type="text" name="description" maxlength="255">
   </label>

   <button class="button" type="submit">Add</button>
  </form>
 </section>

</div>

<!-- Table of registered users. -->
<section class="panel section">
 <h2>Users · <?= count($users) ?></h2>

 <div class="table-wrap">
  <table>
   <thead>
    <tr>
     <th>ID</th>
     <th>Name</th>
     <th>Email</th>
     <th>Role</th>
     <th>Created At</th>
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

<!-- List of categories with editing and deletion forms. -->
<section class="panel section">
 <h2>Categories · <?= count($categories) ?></h2>

 <p class="helper">
  Each category can be edited. Deletion of a category
  with existing transactions is restricted by a PostgreSQL
  foreign key constraint.
 </p>

 <div class="admin-categories">

 <?php foreach ($categories as $category): ?>
  <div class="admin-category">

   <!-- Edit an existing category. -->
   <form method="post" action="/admin.php"
         class="edit-category-form">

    <?= csrf_field() ?>

    <input type="hidden" name="action" value="edit_category">
    <input type="hidden" name="category_id"
           value="<?= (int)$category['id'] ?>">

    <label>Name
     <input type="text" name="name" maxlength="60"
            required value="<?= e($category['name']) ?>">
    </label>

    <label>Description
     <input type="text" name="description" maxlength="255"
            value="<?= e($category['description']) ?>">
    </label>

    <button class="button button-small" type="submit">
     Save
    </button>
   </form>

   <!-- Delete a category by its identifier. -->
   <form method="post" action="/admin.php"
         onsubmit="return confirm('Delete this category?');">

    <?= csrf_field() ?>

    <input type="hidden" name="action" value="delete_category">
    <input type="hidden" name="category_id"
           value="<?= (int)$category['id'] ?>">

    <button class="button button-danger button-small"
            type="submit">Delete</button>
   </form>

  </div>
 <?php endforeach; ?>

 </div>
</section>

<?php
// Generate the common HTML page footer.
page_footer();
?>
