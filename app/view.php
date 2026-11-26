<?php
declare(strict_types=1);

/**
 * Выводит общий заголовок, меню и открывающую разметку страницы.
 *
 * @param string $title Заголовок страницы.
 * @param array<string,mixed>|null $user Текущий пользователь (если есть).
 * @return void
 */
function page_header(string $title, ?array $user = null): void
{
    $titleHtml = e($title);
    $name = $user ? e($user['full_name']) : '';
    $isAdmin = $user && $user['role'] === 'ADMIN';
    $flashMessage = pull_flash();
    echo <<<HTML
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$titleHtml} · NeoBank</title>
  <link rel="stylesheet" href="/assets/style.css">
  <script src="/assets/app.js" defer></script>
</head>
<body>
  <header class="topbar">
    <div class="shell topbar-inner">
      <a class="brand" href="/index.php">neo<span>bank.</span></a>
      <nav class="nav" aria-label="Главное меню">
HTML;
    if ($user) {
        echo '<a href="/dashboard.php">Главная</a>';
        echo '<a href="/operation.php">Новая операция</a>';
        echo '<a href="/history.php">История</a>';
        if ($isAdmin) {
            echo '<a href="/admin.php">Админ-панель</a>';
        }
        echo '<span class="nav-name">' . $name . '</span>';
        echo '<form class="nav-logout" action="/logout.php" method="post">'
            . csrf_field() . '<button class="text-button" type="submit">Выйти</button></form>';
    } else {
        echo '<a href="/index.php">О проекте</a>';
        echo '<a href="/login.php">Войти</a>';
        echo '<a class="pill-link" href="/register.php">Регистрация</a>';
    }
    echo '</nav></div></header><main class="shell content">';
    if ($flashMessage !== null) {
        echo '<div class="notice" role="status">' . e($flashMessage) . '</div>';
    }
}

/**
 * Закрывает общую разметку страницы.
 *
 * @return void
 */
function page_footer(): void
{
    echo '<footer class="footer"></footer>';
    echo '</main></body></html>';
}
