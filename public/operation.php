<?php
declare(strict_types=1);

/**
 * NeoBank — financial transaction creation.
 *
 * File: public/operation.php
 *
 * Purpose:
 * Displays the financial transaction creation form
 * and processes the data submitted by the user.
 *
 * Supported transactions:
 * - INCOME   — incoming funds;
 * - EXPENSE  — outgoing funds;
 * - TRANSFER — transfer between accounts.
 *
 * Main stages:
 * 1. Verify user authentication.
 * 2. Retrieve accounts and categories from PostgreSQL.
 * 3. Retrieve form data using the POST method.
 * 4. Verify the CSRF token.
 * 5. Pass data to the create_transaction() function.
 * 6. Handle the result or exception.
 * 7. Display the form and error messages.
 *
 * Server-side financial data validation is performed
 * by the create_transaction() function in app/finance.php.
 */

// Include the core application modules.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Verify user authentication.
 *
 * require_login() grants access only to
 * authenticated users and returns
 * the current user's data.
 */
$user = require_login();

/**
 * Retrieve the user's bank accounts.
 *
 * The user identifier is converted to an integer.
 * The user_accounts() function returns accounts
 * and their calculated balances.
 */
$accounts = user_accounts((int)$user['id']);

/**
 * Retrieve financial transaction categories.
 *
 * SELECT retrieves category identifiers
 * and names from PostgreSQL.
 *
 * fetchAll() returns the result rows
 * used to populate the dropdown list.
 */
$categories = db()->query(
    'SELECT id, name FROM categories ORDER BY name'
)->fetchAll();

// Variable for storing the error message.
$error = null;

/**
 * Initial form field values.
 *
 * The $old array is used to populate the form.
 * If an error occurs, previously entered user
 * values are preserved on the page.
 */
$old = [
    'transaction_type' => 'EXPENSE',
    'account_id' => '',
    'recipient_number' => '',
    'category_id' => '',
    'amount' => '',
    'operation_date' => date('Y-m-d'),
    'description' => '',
    'confirmed' => '',
];

/**
 * Process the HTTP POST request.
 *
 * The code is executed after the user
 * submits the form using the POST method.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Server-side CSRF token verification.
    verify_post();

    /**
     * Retrieve the submitted field values.
     *
     * array_keys($old) returns the field names.
     * foreach processes them sequentially.
     *
     * is_string() checks the type of the received value.
     * If the value is missing or is not a string,
     * an empty string is used.
     */
    foreach (array_keys($old) as $name) {
        $old[$name] = is_string($_POST[$name] ?? null)
            ? $_POST[$name]
            : '';
    }

    try {

        /**
         * Create a financial transaction.
         *
         * create_transaction() receives:
         * - the current user's identifier;
         * - an array containing financial transaction data.
         *
         * The function validates the data,
         * verifies the user's access to the selected account,
         * checks whether the transaction is allowed
         * and ensures sufficient funds are available.
         *
         * After successful validation, a corresponding
         * record is created in PostgreSQL.
         */
        create_transaction((int)$user['id'], $old);

        // Notification of successful transaction creation.
        flash('Transaction saved successfully.');

        /**
         * Redirect to the user dashboard.
         *
         * After a successful POST request, the user
         * is redirected to dashboard.php.
         */
        redirect('/dashboard.php');

    /**
     * Handle domain-specific errors.
     *
     * DomainException occurs when a transaction
     * violates established business rules:
     * for example, an invalid amount or
     * insufficient available funds.
     */
    } catch (DomainException $exception) {

        $error = $exception->getMessage();

    /**
     * Handle database errors.
     *
     * PDOException occurs when an error
     * arises during interaction with PostgreSQL.
     *
     * Technical details are recorded in the server log.
     * A generic message is displayed to the user
     * without exposing internal system details.
     */
    } catch (PDOException $exception) {

        error_log($exception->getMessage());

        $error = 'Unable to save the transaction. Please try again.';
    }
}

// Generate the HTML page header.
page_header('New Transaction', $user);
?>

<!-- Transaction creation page heading. -->
<div class="page-heading">
 <div>
  <div class="eyebrow">NEW TRANSACTION</div>
  <h1>New Transaction</h1>
  <p>Enter simulated amounts only. All fields are validated in the browser and on the server.</p>
 </div>
</div>

<div class="form-panel panel">

<!-- Display the server-side error message. -->
<?php if ($error): ?>
 <p class="error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<!--
 Financial transaction form.

 method="post" — submits data using the HTTP POST method.
 action="/operation.php" — specifies the PHP handler address.

 data-transaction-form is used by client-side
 JavaScript to control the form's behavior.
-->
<form method="post" action="/operation.php" data-transaction-form>

 <!-- Add the hidden CSRF token. -->
 <?= csrf_field() ?>

 <div class="form-grid">

  <!-- Select the financial transaction type. -->
  <label>Transaction Type
   <select name="transaction_type" required data-type-select>

    <?php
    // Generate the INCOME, EXPENSE and TRANSFER options.
    foreach (
        [
            'INCOME' => 'Deposit',
            'EXPENSE' => 'Expense',
            'TRANSFER' => 'Transfer'
        ] as $value => $label
    ):
    ?>

    <option
        value="<?= e($value) ?>"
        <?= $old['transaction_type'] === $value ? 'selected' : '' ?>
    >
        <?= e($label) ?>
    </option>

    <?php endforeach; ?>

   </select>
  </label>

  <!--
   Select the user's own bank account.

   Only ACTIVE accounts are included in the list.
   The account number and calculated balance are
   displayed before the user creates a transaction.
  -->
  <label>My Account
   <select name="account_id" required>

    <option value="">Select an account</option>

    <?php foreach ($accounts as $account):
        if ($account['status'] !== 'ACTIVE') continue;
    ?>

    <option
        value="<?= (int)$account['id'] ?>"
        <?= $old['account_id'] === (string)$account['id'] ? 'selected' : '' ?>
    >
        <?= e($account['account_number']) ?>
        (<?= e(show_money($account['balance_cents'])) ?>)
    </option>

    <?php endforeach; ?>

   </select>
  </label>

  <!--
   Recipient account number.

   This field is intended for TRANSFER transactions.
   Its visibility is controlled by the client-side script,
   while the value is validated on the server.
  -->
  <label class="recipient-field">
   Recipient Account Number (transfers only)

   <input
       type="text"
       name="recipient_number"
       maxlength="24"
       placeholder="NB-MDL-1003"
       value="<?= e($old['recipient_number']) ?>"
       data-recipient
   >
  </label>

  <!--
   Select the transaction category.

   The list is populated using data from the categories table.
   The category_id is submitted instead of the category name.
  -->
  <label>Category
   <select name="category_id" required>

    <option value="">Select a category</option>

    <?php foreach ($categories as $category): ?>

    <option
        value="<?= (int)$category['id'] ?>"
        <?= $old['category_id'] === (string)$category['id'] ? 'selected' : '' ?>
    >
        <?= e($category['name']) ?>
    </option>

    <?php endforeach; ?>

   </select>
  </label>

  <!--
   Transaction amount.

   The min, max and step attributes define
   browser-side validation constraints.
   Independent server-side validation is performed
   in create_transaction().
  -->
  <label>Amount (MDL)
   <input
       type="number"
       name="amount"
       min="0.01"
       max="999999999999.99"
       step="0.01"
       required
       value="<?= e($old['amount']) ?>"
       placeholder="250.00"
   >
  </label>

  <!--
   Financial transaction date.

   The current date is selected by default.
   The max attribute prevents future dates
   from being selected in the browser.
  -->
  <label>Date
   <input
       type="date"
       name="operation_date"
       max="<?= e(date('Y-m-d')) ?>"
       required
       value="<?= e($old['operation_date']) ?>"
   >
  </label>

 </div>

 <!--
  Optional transaction description.

  The maximum allowed length is 255 characters.
  e() escapes special HTML characters.
 -->
 <label>Description (optional)
  <textarea
      name="description"
      maxlength="255"
      rows="3"
      placeholder="For example, grocery payment"
  ><?= e($old['description']) ?></textarea>
 </label>

 <!--
  Transaction confirmation.

  The confirmed value is submitted to the server.
  Its validation must not rely solely
  on the HTML required attribute.
 -->
 <label class="check-row">
  <input
      type="checkbox"
      name="confirmed"
      value="1"
      required
      <?= $old['confirmed'] === '1' ? 'checked' : '' ?>
  >
  I confirm this simulated transaction.
 </label>

 <!-- Submit the form using the POST method. -->
 <button type="submit" class="button">
  Save Transaction
 </button>

</form>
</div>

<?php
// Generate the HTML page footer.
page_footer();
?>