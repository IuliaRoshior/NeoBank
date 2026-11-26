<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
if (current_user()) {
    redirect('/dashboard.php');
}
$error = null;
$fullName = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_post();
    $captchaValid = captcha_verify('register', trim((string)($_POST['captcha_answer'] ?? '')));
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    if (!$captchaValid) {
        $error = 'Неверный ответ CAPTCHA или время проверки истекло. Решите новый пример.';
    } elseif ($fullName === '' || text_length($fullName) > 100) {
        $error = 'Укажите имя длиной до 100 символов.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || text_length($email) > 254) {
        $error = 'Введите корректный email.';
    } elseif (strlen($password) < 10 || strlen($password) > 128) {
        $error = 'Пароль должен содержать от 10 до 128 символов.';
    } else {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?) RETURNING id'
            );
            $stmt->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT), 'USER']);
            $userId = (int)$stmt->fetchColumn();
            // Генерируется случайный номер без доступа пользователя к выбору чужого ID.
            $accountNumber = 'NB' . strtoupper(bin2hex(random_bytes(10)));
            $stmt = $pdo->prepare('INSERT INTO accounts (user_id, account_number) VALUES (?, ?)');
            $stmt->execute([$userId, $accountNumber]);
            $pdo->commit();
            login_user($userId);
            redirect('/dashboard.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $error = $exception->getCode() === '23505'
                ? 'Пользователь с таким email уже зарегистрирован.'
                : 'Не удалось создать учётную запись. Повторите попытку.';
        }
    }
}
page_header('Регистрация');
?>
<section class="auth-layout">
 <div class="auth-panel"><div class="eyebrow">JOIN NEOBANK</div><h1>Начни с чистого счёта</h1><p>Создай учебный банковский аккаунт — первый виртуальный счёт появится автоматически.</p></div>
 <div class="panel auth-form"><h2>Регистрация</h2>
  <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" action="/register.php">
    <?= csrf_field() ?>
    <label>Имя и фамилия<input type="text" name="full_name" maxlength="100" required autocomplete="name" value="<?= e($fullName) ?>"></label>
    <label>Email<input type="email" name="email" maxlength="254" required autocomplete="email" value="<?= e($email) ?>"></label>
    <label>Пароль<input type="password" name="password" minlength="10" maxlength="128" required autocomplete="new-password"></label>
    <?= captcha_field('register') ?>
    <button type="submit" class="button wide">Создать аккаунт</button>
  </form>
  <p class="helper">Есть аккаунт? <a href="/login.php">Войти</a></p>
 </div>
</section>
<?php page_footer(); ?>
