<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
if (current_user()) {
    redirect('/dashboard.php');
}
$error = null;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_post();
    $captchaValid = captcha_verify('login', trim((string)($_POST['captcha_answer'] ?? '')));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    if (!$captchaValid) {
        $error = 'Неверный ответ CAPTCHA или время проверки истекло. Решите новый пример.';
    } else {
        $query = db()->prepare('SELECT id, password_hash FROM users WHERE LOWER(email) = ?');
        $query->execute([$email]);
        $user = $query->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Неверный email или пароль.';
        } else {
            login_user((int)$user['id']);
            redirect('/dashboard.php');
        }
    }
}
page_header('Вход');
?>
<section class="auth-layout">
 <div class="auth-panel"><div class="eyebrow">WELCOME BACK</div><h1>С возвращением</h1><p>Войди, чтобы просматривать счета и историю учебных операций.</p></div>
 <div class="panel auth-form">
  <h2>Вход в NeoBank</h2>
  <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" action="/login.php">
   <?= csrf_field() ?>
   <label>Email<input type="email" name="email" maxlength="254" autocomplete="username" required value="<?= e($email) ?>"></label>
   <label>Пароль<input type="password" name="password" autocomplete="current-password" required></label>
   <?= captcha_field('login') ?>
   <button type="submit" class="button wide">Войти</button>
  </form>
  <p class="helper">Нет аккаунта? <a href="/register.php">Зарегистрироваться</a></p>
 </div>
</section>
<?php page_footer(); ?>
