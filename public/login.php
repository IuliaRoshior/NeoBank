<?php
declare(strict_types=1);

/**
 * NeoBank — user authentication.
 *
 * File: public/login.php
 *
 * Purpose:
 * Displays the login form and processes authentication data.
 *
 * Authentication stages:
 * 1. Check the existing user session.
 * 2. Retrieve form data using the POST method.
 * 3. Verify the CSRF token and CAPTCHA.
 * 4. Find the user in PostgreSQL by email.
 * 5. Verify the password against the stored hash.
 * 6. Create an authenticated session.
 * 7. Redirect the user to the dashboard.
 *
 * Security:
 * - server-side data processing;
 * - CSRF protection;
 * - CAPTCHA;
 * - prepared SQL statement using PDO;
 * - password verification using password_verify();
 * - escaping output values.
 */

// Include the core application modules.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Check the current authentication status.
 *
 * If the user is already logged in,
 * repeated authentication is not required.
 *
 * current_user() returns the current user's
 * data or null.
 */
if (current_user()) {
    redirect('/dashboard.php');
}

// Variable for storing the error message.
$error = null;

// Initial value of the email field.
$email = '';

/**
 * Process the submitted login form.
 *
 * Checking REQUEST_METHOD determines
 * whether the request was sent using POST.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /**
     * Verify the CSRF token.
     *
     * verify_post() checks the validity
     * of the submitted form's security token.
     */
    verify_post();

    /**
     * Server-side CAPTCHA verification.
     *
     * captcha_verify() receives:
     * - 'login' — the form identifier;
     * - the answer entered by the user.
     *
     * The verification result is a boolean:
     * true — the answer is correct;
     * false — the answer is incorrect or expired.
     */
    $captchaValid = captcha_verify(
        'login',
        trim((string)($_POST['captcha_answer'] ?? ''))
    );

    /**
     * Retrieve authentication data.
     *
     * $_POST contains the submitted field values.
     *
     * trim() removes whitespace from both ends of a string.
     * strtolower() converts the email to lowercase.
     *
     * The password is retained in its original form
     * only for verification and is not displayed on the page.
     */
    $email = strtolower(
        trim((string)($_POST['email'] ?? ''))
    );

    $password = (string)($_POST['password'] ?? '');

    /**
     * Check the CAPTCHA verification result.
     *
     * Authentication is not performed if verification fails.
     */
    if (!$captchaValid) {

        $error = 'Incorrect CAPTCHA answer or verification has expired. Please solve the new challenge.';

    } else {

        /**
         * Find the user by email.
         *
         * SELECT retrieves the following fields from the users table:
         * - id — the user identifier;
         * - password_hash — the stored password hash.
         *
         * LOWER(email) allows case-insensitive
         * email comparison.
         *
         * prepare() creates a prepared statement,
         * where ? represents a parameter placeholder.
         */
        $query = db()->prepare(
            'SELECT id, password_hash
             FROM users
             WHERE LOWER(email) = ?'
        );

        /**
         * Execute the SQL statement.
         *
         * execute() passes the email value
         * separately from the SQL statement text.
         */
        $query->execute([$email]);

        /**
         * Retrieve the query result.
         *
         * fetch() returns a single user record
         * or false if no matching user is found.
         */
        $user = $query->fetch();

        /**
         * Verify user credentials.
         *
         * !$user checks whether the user exists.
         *
         * password_verify() checks whether
         * the entered password matches the stored hash.
         *
         * The original password is not stored in PostgreSQL.
         *
         * The error message is identical for
         * an unknown email and an incorrect password.
         */
        if (
            !$user ||
            !password_verify(
                $password,
                $user['password_hash']
            )
        ) {

            $error = 'Incorrect email or password.';

        } else {

            /**
             * Successful authentication.
             *
             * login_user() stores the user identifier
             * in the PHP session.
             */
            login_user((int)$user['id']);

            // Redirect to the user dashboard.
            redirect('/dashboard.php');
        }
    }
}

// Generate the HTML page header.
page_header('Sign In');
?>

<!-- Main section of the login page. -->
<section class="auth-layout">

 <!-- Informational section of the page. -->
 <div class="auth-panel">
  <div class="eyebrow">WELCOME BACK</div>
  <h1>Welcome back</h1>
  <p>Sign in to view your accounts and simulated transaction history.</p>
 </div>

 <!-- User login form. -->
 <div class="panel auth-form">

  <h2>Sign in to NeoBank</h2>

  <!-- Display the error returned by the PHP handler. -->
  <?php if ($error): ?>
   <p class="error" role="alert">
    <?= e($error) ?>
   </p>
  <?php endif; ?>

  <!--
   Login form.

   method="post" — submits data using the POST method.
   action="/login.php" — specifies the handler address.

   Form data is passed to PHP through $_POST.
  -->
  <form method="post" action="/login.php">

   <!-- Hidden field containing the CSRF token. -->
   <?= csrf_field() ?>

   <!--
    Email field.

    The type, maxlength and required attributes
    define browser-side validation constraints.
   -->
   <label>Email
    <input
        type="email"
        name="email"
        maxlength="254"
        autocomplete="username"
        required
        value="<?= e($email) ?>"
    >
   </label>

   <!--
    Password field.

    type="password" hides characters during input.
    The password value is not returned to the HTML
    when the form is displayed again.
   -->
   <label>Password
    <input
        type="password"
        name="password"
        autocomplete="current-password"
        required
    >
   </label>

   <!--
    Generate a mathematical CAPTCHA.

    captcha_field() displays the challenge
    and an input field for the user's answer.
   -->
   <?= captcha_field('login') ?>

   <!-- Submit data for server-side verification. -->
   <button type="submit" class="button wide">
    Sign In
   </button>

  </form>

  <!-- Link to the registration page. -->
  <p class="helper">
   Don't have an account?
   <a href="/register.php">Create an account</a>
  </p>

 </div>
</section>

<?php
// Generate the HTML page footer.
page_footer();
?>