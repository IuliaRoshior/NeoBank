<?php
declare(strict_types=1);

/**
 * Escapes text before inserting it into HTML.
 *
 * @param mixed $value Value to be displayed.
 * @return string HTML-safe text.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Redirects the browser to an internal URL.
 *
 * @param string $path Internal website path starting with /.
 * @return never Terminates the current request.
 */
function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/**
 * Generates or retrieves a CSRF protection token for POST forms.
 *
 * @return string Random token for the current session.
 */
function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Generates a hidden CSRF field for the form.
 *
 * @return string HTML markup of the hidden field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Requires a POST request and a matching CSRF token.
 *
 * @return void
 */
function verify_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        exit('Form verification failed. Refresh the page and try again.');
    }
}

/**
 * Retrieves the current user using the identifier stored in the session.
 *
 * @return array<string,mixed>|null User data or null if not authenticated.
 */
function current_user(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id)) {
        return null;
    }
    $query = db()->prepare('SELECT id, full_name, email, role FROM users WHERE id = ?');
    $query->execute([$id]);
    $user = $query->fetch();
    return $user ?: null;
}

/**
 * Verifies authentication and redirects unauthenticated visitors to the login form.
 *
 * @return array<string,mixed> Authenticated user.
 */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        redirect('/login.php');
    }
    return $user;
}

/**
 * Verifies the administrator role on the server.
 *
 * @return array<string,mixed> Authenticated administrator.
 */
function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'ADMIN') {
        http_response_code(403);
        exit('Access restricted to administrators.');
    }
    return $user;
}

/**
 * Sets authentication data after successful password verification.
 *
 * @param int $userId User identifier.
 * @return void
 */
function login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Destroys the authentication session and its cookie.
 *
 * @return void
 */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

/**
 * Stores a short notification between POST and GET requests.
 *
 * @param string $message Message for the user.
 * @return void
 */
function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

/**
 * Retrieves a one-time notification from the session.
 *
 * @return string|null Message or null.
 */
function pull_flash(): ?string
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_string($message) ? $message : null;
}

/**
 * Returns the string length in UTF-8 characters when mbstring is available.
 *
 * @param string $value Text to be checked.
 * @return int String length.
 */
function text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}