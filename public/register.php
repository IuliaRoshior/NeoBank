<?php
declare(strict_types=1);

/**
 * NeoBank — user registration.
 *
 * File: public/register.php
 *
 * Purpose:
 * Displays the registration form and processes
 * new user data on the PHP server.
 *
 * Registration stages:
 * 1. Check the current authentication status.
 * 2. Retrieve data using the POST method.
 * 3. Verify the CSRF token and CAPTCHA.
 * 4. Perform server-side validation of the name, email and password.
 * 5. Hash the password.
 * 6. Add the user to PostgreSQL.
 * 7. Automatically create a bank account.
 * 8. Create a user session.
 *
 * Security:
 * - server-side data validation;
 * - prepared SQL statements using PDO;
 * - password hashing;
 * - PostgreSQL transaction;
 * - CSRF protection;
 * - mathematical CAPTCHA.
 */

// Include the application configuration and functions.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Check the current authentication status.
 *
 * If the user is already authenticated,
 * registration is not required again.
 */
if (current_user()) {
    redirect('/dashboard.php');
}

// Initial values of the form variables.
$error = null;
$fullName = '';
$email = '';

/**
 * Process the registration form.
 *
 * Executed only after receiving
 * an HTTP POST request.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Server-side CSRF token verification.
    verify_post();

    /**
     * Verify the CAPTCHA.
     *
     * captcha_verify() receives the form identifier
     * and the user's answer.
     *
     * Returns true if verification succeeds,
     * otherwise false.
     */
    $captchaValid = captcha_verify(
        'register',
        trim((string)($_POST['captcha_answer'] ?? ''))
    );

    /**
     * Retrieve data from the POST request.
     *
     * trim() removes whitespace from both ends of the string.
     * strtolower() converts the email to lowercase.
     * Missing values are replaced with an empty string.
     */
    $fullName = trim(
        (string)($_POST['full_name'] ?? '')
    );

    $email = strtolower(
        trim((string)($_POST['email'] ?? ''))
    );

    $password = (string)($_POST['password'] ?? '');

    /**
     * Check the CAPTCHA verification result.
     *
     * If the answer is incorrect or the challenge has
     * expired, registration is not performed.
     */
    if (!$captchaValid) {

        $error = 'Incorrect CAPTCHA answer or verification has expired. Please solve the new challenge.';

    /**
     * Server-side validation of the user's name.
     *
     * The name is required.
     * The maximum length is 100 characters.
     */
    } elseif ($fullName === '' || text_length($fullName) > 100) {

        $error = 'Enter a name of up to 100 characters.';

    /**
     * Server-side email validation.
     *
     * FILTER_VALIDATE_EMAIL checks the email address format.
     * The maximum length is 254 characters.
     *
     * Validation is performed by PHP,
     * independently of HTML form constraints.
     */
    } elseif (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        text_length($email) > 254
    ) {

        $error = 'Enter a valid email address.';

    /**
     * Validate the password length.
     *
     * The allowed length is between 10 and 128 bytes.
     * strlen() returns the string length in bytes.
     */
    } elseif (
        strlen($password) < 10 ||
        strlen($password) > 128
    ) {

        $error = 'The password must contain between 10 and 128 characters.';

    } else {

        /**
         * Retrieve the PDO connection to PostgreSQL.
         *
         * db() returns the connection object
         * used to execute SQL queries.
         */
        $pdo = db();

        try {

            /**
             * Begin the database transaction.
             *
             * User registration and the creation of
             * the user's bank account must complete
             * together, without partial persistence.
             */
            $pdo->beginTransaction();

            /**
             * Prepare the SQL statement to create a user.
             *
             * INSERT adds a record to the users table.
             * RETURNING id returns the identifier
             * of the newly created user.
             *
             * The ? symbols represent query parameters,
             * whose values are passed through execute().
             */
            $stmt = $pdo->prepare(
                'INSERT INTO users (full_name, email, password_hash, role)
                 VALUES (?, ?, ?, ?) RETURNING id'
            );

            /**
             * Execute the INSERT statement.
             *
             * password_hash() generates a password hash.
             * Standard registration assigns the USER role.
             */
            $stmt->execute([
                $fullName,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                'USER'
            ]);

            /**
             * Retrieve the user identifier.
             *
             * fetchColumn() returns the value
             * of the first column in the RETURNING id result.
             */
            $userId = (int)$stmt->fetchColumn();

            /**
             * Generate a virtual account number.
             *
             * random_bytes(10) generates 10 random bytes.
             * bin2hex() converts them into a hexadecimal string.
             * strtoupper() converts letters to uppercase.
             *
             * The user cannot manually specify
             * the owner identifier of the account being created.
             */
            $accountNumber = 'NB' . strtoupper(
                bin2hex(random_bytes(10))
            );

            /**
             * Create the user's bank account.
             *
             * The new account is associated with the user
             * through the accounts.user_id foreign key.
             */
            $stmt = $pdo->prepare(
                'INSERT INTO accounts (user_id, account_number)
                 VALUES (?, ?)'
            );

            $stmt->execute([
                $userId,
                $accountNumber
            ]);

            /**
             * Commit the transaction.
             *
             * commit() saves the newly created user
             * and their bank account.
             */
            $pdo->commit();

            /**
             * Automatically authenticate the user.
             *
             * login_user() creates an authenticated
             * user session.
             */
            login_user($userId);

            // Redirect to the dashboard.
            redirect('/dashboard.php');

        /**
         * Handle PostgreSQL errors.
         *
         * If an error occurs, the transaction is rolled back.
         * The user and their account must not
         * remain partially created.
         */
        } catch (PDOException $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Record the technical error in the server log.
            error_log($exception->getMessage());

            /**
             * SQLSTATE code 23505 indicates
             * a UNIQUE constraint violation.
             *
             * In all other cases, a generic
             * error message is displayed.
             */
            $error = $exception->getCode() === '23505'
                ? 'A user with this email address is already registered.'
                : 'Unable to create the account. Please try again.';
        }
    }
}

// Generate the page header.
page_header('Registration');
?>

<!-- Main section of the registration page. -->
<section class="auth-layout">

 <!-- Informational section of the page. -->
 <div class="auth-panel">
  <div class="eyebrow">JOIN NEOBANK</div>
  <h1>Start with a fresh account</h1>
 </div>

 <!-- User registration form. -->
 <div class="panel auth-form">

  <h2>Registration</h2>

  <!-- Display the server-side error message. -->
  <?php if ($error): ?>
   <p class="error" role="alert">
    <?= e($error) ?>
   </p>
  <?php endif; ?>

  <!--
   The form submits data using the POST method.
   PHP processes the data in the current file.
  -->
  <form method="post" action="/register.php">

    <!-- Generate the hidden CSRF token. -->
    <?= csrf_field() ?>

    <!--
     Full name field.

     required and maxlength perform initial
     validation in the browser.
    -->
    <label>Full Name
     <input
         type="text"
         name="full_name"
         maxlength="100"
         required
         autocomplete="name"
         value="<?= e($fullName) ?>"
     >
    </label>

    <!-- Email field. -->
    <label>Email
     <input
         type="email"
         name="email"
         maxlength="254"
         required
         autocomplete="email"
         value="<?= e($email) ?>"
     >
    </label>

    <!--
     Password field.

     type="password" hides the entered characters.
     minlength and maxlength define browser constraints.
     The password is not returned to the HTML after an error.
    -->
    <label>Password
     <input
         type="password"
         name="password"
         minlength="10"
         maxlength="128"
         required
         autocomplete="new-password"
     >
    </label>

    <!-- Mathematical CAPTCHA for registration. -->
    <?= captcha_field('register') ?>

    <!-- Submit the form to the server. -->
    <button type="submit" class="button wide">
     Create an Account
    </button>

  </form>

  <!-- Link to the login page. -->
  <p class="helper">
   Already have an account?
   <a href="/login.php">Sign In</a>
  </p>

 </div>
</section>

<?php
// Generate the HTML page footer.
page_footer();
?>
