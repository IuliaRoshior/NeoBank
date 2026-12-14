<?php
declare(strict_types=1);

/**
 * NeoBank — user dashboard.
 *
 * File: public/dashboard.php
 *
 * Purpose:
 * Displays financial information for an authenticated
 * user: bank accounts, total balance,
 * and the eight most recent transactions.
 *
 * Main operations:
 * 1. Verify user authentication.
 * 2. Retrieve the user's bank accounts.
 * 3. Calculate the total balance.
 * 4. Retrieve recent transactions from PostgreSQL.
 * 5. Determine the direction of each transaction.
 * 6. Display financial data in HTML.
 *
 * Security:
 * - access restricted to authenticated users;
 * - transactions filtered by user ID;
 * - parameterized SQL query using PDO;
 * - data escaping before HTML output.
 */

// Include the core application functions.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Verify user authentication.
 *
 * require_login() grants access to the dashboard
 * only to authenticated users.
 *
 * Returns the current user's data,
 * including their identifier and name.
 */
$user = require_login();

/**
 * Retrieve the user's bank accounts.
 *
 * user_accounts() receives the user ID
 * and returns their accounts with calculated balances.
 */
$accounts = user_accounts((int)$user['id']);

/**
 * Calculate the user's total balance.
 *
 * array_column() extracts all balance_cents
 * field values from the accounts array.
 *
 * array_sum() adds the retrieved values together.
 *
 * The balance is calculated in minor currency
 * units — bani — to avoid floating-point
 * calculation errors.
 */
$totalCents = array_sum(
    array_column($accounts, 'balance_cents')
);

/**
 * Prepare the SQL query for recent transactions.
 *
 * The following fields are selected from the transactions table:
 * - transaction identifier;
 * - transaction date and type;
 * - amount and description;
 * - sender and recipient account numbers;
 * - account owner identifiers;
 * - category name.
 *
 * JOIN operations are used to combine tables.
 *
 * LEFT JOIN allows transactions to be retrieved
 * even if one of the accounts is not specified.
 *
 * JOIN categories adds the category name.
 *
 * WHERE restricts the results to transactions
 * in which the user is either the sender
 * or the recipient.
 *
 * ORDER BY sorts transactions from newest to oldest.
 * LIMIT 8 restricts the number of records.
 */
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

/**
 * Execute the prepared SQL query.
 *
 * Both parameters receive the current user's ID.
 *
 * The first parameter checks the sender,
 * while the second checks the recipient
 * of the financial transaction.
 */
$recent->execute([
    $user['id'],
    $user['id']
]);

/**
 * Retrieve the SQL query results.
 *
 * fetchAll() returns an array of rows
 * containing information about recent transactions.
 */
$transactions = $recent->fetchAll();

// Generate the dashboard header.
page_header('Dashboard', $user);
?>

<!-- Dashboard heading. -->
<div class="page-heading">
  <div>
    <div class="eyebrow">OVERVIEW</div>

    <!-- e() escapes the user's name for safe output. -->
    <h1>Hello, <?= e($user['full_name']) ?></h1>

    <p>Here's what's happening with your virtual accounts.</p>
  </div>

  <!-- Link to the financial transaction creation form. -->
  <a class="button" href="/operation.php">+ New Transaction</a>
</div>

<div class="dashboard-grid">

  <!-- User's total balance panel. -->
  <section class="balance-panel">

    <span>Total Balance</span>

    <!--
     show_money() formats the amount for display.
     The value is passed in minor currency units.
    -->
    <h2><?= e(show_money((int)$totalCents)) ?></h2>

    <p>All active and blocked accounts · simulated currency</p>

    <div class="balance-decoration"></div>
  </section>

  <!-- List of the user's bank accounts. -->
  <section class="panel">

    <h2>My Accounts</h2>

    <!-- Message displayed when no bank accounts exist. -->
    <?php if (!$accounts): ?>
      <p>No accounts have been opened yet.</p>
    <?php endif; ?>

    <!--
     foreach iterates through the current user's accounts.

     The following information is displayed for each account:
     - account number;
     - status;
     - currency;
     - current balance.
    -->
    <?php foreach ($accounts as $account): ?>

      <div class="account-row">

        <div>
          <strong><?= e($account['account_number']) ?></strong>

          <small>
            <?= e($account['status']) ?>
            ·
            <?= e($account['currency']) ?>
          </small>
        </div>

        <strong>
          <?= e(show_money($account['balance_cents'])) ?>
        </strong>

      </div>

    <?php endforeach; ?>

  </section>
</div>

<!-- Table of recent financial transactions. -->
<section class="panel section">

  <div class="section-title">

    <h2>Recent Transactions</h2>

    <!-- Link to the complete transaction history. -->
    <a href="/history.php">View All Transactions →</a>

  </div>

  <div class="table-wrap">
    <table>

      <thead>
        <tr>
          <th>Date</th>
          <th>Type</th>
          <th>Category</th>
          <th>Description</th>
          <th>Amount</th>
        </tr>
      </thead>

      <tbody>

      <?php
      /**
       * Process the retrieved financial transactions.
       *
       * For each transaction, determine whether
       * the user is the sender or the recipient
       * of the funds.
       */
      foreach ($transactions as $transaction):

          /**
           * Check the outgoing transaction direction.
           *
           * $outgoing = true if the user
           * owns the sender's account.
           */
          $outgoing =
              $transaction['source_user'] !== null &&
              (int)$transaction['source_user'] === (int)$user['id'];

          /**
           * Check the incoming transaction direction.
           *
           * $incoming = true if the user
           * owns the recipient's account.
           */
          $incoming =
              $transaction['target_user'] !== null &&
              (int)$transaction['target_user'] === (int)$user['id'];

          /**
           * Determine the displayed transaction sign.
           *
           * −  — outgoing transaction;
           * +  — incoming transaction;
           * ↔  — transaction between the user's own accounts
           *      or a transaction without a clear direction.
           */
          $sign = $outgoing && !$incoming
              ? '−'
              : ($incoming && !$outgoing ? '+' : '↔');
      ?>

        <!-- Table row containing transaction data. -->
        <tr>

          <td><?= e($transaction['operation_date']) ?></td>

          <td><?= e($transaction['transaction_type']) ?></td>

          <td><?= e($transaction['category']) ?></td>

          <td><?= e($transaction['description'] ?? '—') ?></td>

          <td>
            <strong>
              <?=
                  e(
                      $sign . ' ' .
                      show_money(
                          money_to_cents($transaction['amount'])
                      )
                  )
              ?>
            </strong>
          </td>

        </tr>

      <?php endforeach; ?>

      <!-- Message displayed when the user has no transactions. -->
      <?php if (!$transactions): ?>
        <tr>
          <td colspan="5">No transactions yet.</td>
        </tr>
      <?php endif; ?>

      </tbody>
    </table>
  </div>
</section>

<?php
// Generate the HTML page footer.
page_footer();
?>