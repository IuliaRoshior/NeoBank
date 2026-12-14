<?php
declare(strict_types=1);

/**
 * NeoBank — main page of the web application.
 *
 * File: public/index.php
 *
 * Purpose:
 * Displays general information about NeoBank,
 * statistics of virtual accounts and transactions,
 * as well as financial transaction categories.
 *
 * Data is loaded directly from PostgreSQL
 * every time the page is opened.
 *
 * The page is accessible to all visitors,
 * including unauthenticated users.
 */

// Include the core application functions and configuration.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Retrieve the number of virtual accounts.
 *
 * SELECT COUNT(*) counts records in the accounts table.
 * db() returns a PDO connection to PostgreSQL.
 * query() executes the SQL query.
 * fetchColumn() returns the value of the first column.
 *
 * The result is converted to an integer (int).
 */
$accountsCount = (int)db()->query(
    'SELECT COUNT(*) FROM accounts'
)->fetchColumn();

/**
 * Retrieve the total number of financial transactions.
 *
 * COUNT(*) counts rows in the transactions table.
 * The value is displayed in the main page statistics.
 */
$operationsCount = (int)db()->query(
    'SELECT COUNT(*) FROM transactions'
)->fetchColumn();

/**
 * Retrieve the list of transaction categories.
 *
 * SELECT retrieves the category name and description.
 * FROM specifies the categories table.
 * ORDER BY name sorts categories by name.
 * LIMIT 5 restricts the number of results.
 *
 * fetchAll() returns an array of rows.
 */
$categories = db()->query(
    'SELECT name, description
     FROM categories
     ORDER BY name
     LIMIT 5'
)->fetchAll();

/**
 * Generate the upper part of the page.
 *
 * page_header() displays the common website header.
 * current_user() provides the current user's data
 * or null if the visitor is not authenticated.
 */
page_header('Welcome', current_user());
?>

<!-- Main informational section of the application. -->
<section class="hero">

  <div class="hero-text">
    <div class="eyebrow">BANKING, MADE SIMPLE</div>

    <h1>Your finances,<br><em>under your control.</em></h1>

    <p>Create virtual accounts, track transactions and transfer simulated funds. No real payments involved.</p>

    <!-- Registration and authentication links. -->
    <div class="actions">
      <a class="button" href="/register.php">Create an account</a>
      <a class="button button-outline" href="/login.php">Sign in</a>
    </div>
  </div>

  <!-- Decorative virtual bank card. -->
  <div class="hero-card" aria-label="Virtual card example">
    <div class="card-top">
      <span>NEOBANK</span>
      <span class="card-icon">✦</span>
    </div>

    <div class="card-chip">◩</div>

    <div class="card-number">
      •••• &nbsp; •••• &nbsp; •••• &nbsp; 1024
    </div>

    <div class="card-bottom">
      <span>DEMO ACCOUNT</span>
      <strong>MDL</strong>
    </div>
  </div>

</section>

<!--
 Statistics section.

 Values are calculated on the PHP server
 based on the results of SQL queries.
-->
<section class="section">

  <div class="section-title">
    <div>
      <div class="eyebrow">LIVE FROM POSTGRESQL</div>
      <h2>Our demo bank in numbers</h2>
    </div>
  </div>

  <div class="stats">

    <!-- Number of bank accounts. -->
    <div class="stat">
      <span>Virtual accounts</span>
      <strong><?= $accountsCount ?></strong>
    </div>

    <!-- Number of transactions in the database. -->
    <div class="stat">
      <span>Transaction records</span>
      <strong><?= $operationsCount ?></strong>
    </div>

    <!-- Number of displayed categories (maximum 5). -->
    <div class="stat">
      <span>Expense categories</span>
      <strong><?= count($categories) ?> displayed</strong>
    </div>

  </div>

</section>

<!-- Financial transaction categories. -->
<section class="section">

  <div class="section-title">
    <div class="eyebrow">CATEGORIES</div>
    <h2>Transaction categories</h2>
  </div>

  <div class="category-grid">

    <!--
     foreach iterates through the categories retrieved from PostgreSQL.
     A separate HTML card is created for each category.
    -->
    <?php foreach ($categories as $category): ?>

      <div class="category-card">

        <span class="category-icon">✳</span>

        <!--
         e() escapes special HTML characters,
         protecting the page against HTML injection.
        -->
        <h3><?= e($category['name']) ?></h3>

        <!-- If the description is missing, display the default text. -->
        <p><?= e($category['description'] ?: 'No description') ?></p>

      </div>

    <?php endforeach; ?>

  </div>

</section>

<?php
// Generate the common page footer.
page_footer();
?>