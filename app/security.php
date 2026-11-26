<?php
declare(strict_types=1);

/**
 * Экранирует текст перед вставкой в HTML.
 *
 * @param mixed $value Выводимое значение.
 * @return string Безопасный для HTML текст.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Перенаправляет браузер на внутренний адрес.
 *
 * @param string $path Путь внутри сайта, начиная с /.
 * @return never Завершает текущий запрос.
 */
function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/**
 * Генерирует или возвращает токен защиты POST-форм от CSRF.
 *
 * @return string Случайный токен текущей сессии.
 */
function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Печатает скрытое поле CSRF для формы.
 *
 * @return string HTML-разметка скрытого поля.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Требует POST-запрос и совпадение CSRF-токена.
 *
 * @return void
 */
function verify_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Метод не разрешён.');
    }
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        exit('Ошибка проверки формы. Обновите страницу и повторите попытку.');
    }
}

/**
 * Получает актуального пользователя по идентификатору из сессии.
 *
 * @return array<string,mixed>|null Пользователь или null без авторизации.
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
 * Проверяет аутентификацию и перенаправляет гостя на форму входа.
 *
 * @return array<string,mixed> Авторизованный пользователь.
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
 * Проверяет административную роль на сервере.
 *
 * @return array<string,mixed> Авторизованный администратор.
 */
function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'ADMIN') {
        http_response_code(403);
        exit('Доступ только для администратора.');
    }
    return $user;
}

/**
 * Устанавливает данные аутентификации после правильного пароля.
 *
 * @param int $userId Идентификатор пользователя.
 * @return void
 */
function login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Уничтожает сессию авторизации и её cookie.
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
 * Запоминает короткое сообщение между POST и GET.
 *
 * @param string $message Сообщение для пользователя.
 * @return void
 */
function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

/**
 * Читает одноразовое сообщение из сессии.
 *
 * @return string|null Сообщение или null.
 */
function pull_flash(): ?string
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_string($message) ? $message : null;
}

/**
 * Возвращает длину строки в символах UTF-8 при доступном mbstring.
 *
 * @param string $value Проверяемый текст.
 * @return int Длина строки.
 */
function text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}
