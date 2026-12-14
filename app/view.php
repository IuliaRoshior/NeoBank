<?php
declare(strict_types=1);

/**
 * Renders the common header, navigation menu and opening page markup.
 *
 * @param string $title Page title.
 * @param array<string,mixed>|null $user Current user (if available).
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
<html lang="en">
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
      <nav class="nav" aria-label="Main navigation">
HTML;
    if ($user) {
        echo '<a href="/dashboard.php">Dashboard</a>';
        echo '<a href="/operation.php">New Transaction</a>';
        echo '<a href="/history.php">History</a>';
        if ($isAdmin) {
            echo '<a href="/admin.php">Admin Panel</a>';
        }
        echo '<span class="nav-name">' . $name . '</span>';
        echo '<form class="nav-logout" action="/logout.php" method="post">'
            . csrf_field() . '<button class="text-button" type="submit">Sign Out</button></form>';
    } else {
        echo '<a href="/index.php">About</a>';
        echo '<a href="/login.php">Sign In</a>';
        echo '<a class="pill-link" href="/register.php">Sign Up</a>';
    }
    echo '</nav></div></header><main class="shell content">';
    if ($flashMessage !== null) {
        echo '<div class="notice" role="status">' . e($flashMessage) . '</div>';
    }
}

/**
 * Closes the common page markup.
 *
 * @return void
 */
function page_footer(): void
{
    echo '<footer class="footer"></footer>';
    echo '</main></body></html>';
}