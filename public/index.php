<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

// Все показатели запрашиваются из PostgreSQL при каждом открытии страницы.
$accountsCount = (int)db()->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
$operationsCount = (int)db()->query('SELECT COUNT(*) FROM transactions')->fetchColumn();
$categories = db()->query('SELECT name, description FROM categories ORDER BY name LIMIT 5')->fetchAll();

page_header('Добро пожаловать', current_user());
?>
<section class="hero">
  <div class="hero-text">
    <div class="eyebrow">BANKING, MADE SIMPLE</div>
    <h1>Финансы под<br><em>твоим контролем.</em></h1>
    <p>Создавай виртуальные счета, отслеживай операции и переводи учебные средства. Никаких реальных платежей.</p>
    <div class="actions">
      <a class="button" href="/register.php">Создать аккаунт</a>
      <a class="button button-outline" href="/login.php">Войти</a>
    </div>
  </div>
  <div class="hero-card" aria-label="Пример виртуальной карты">
    <div class="card-top"><span>NEOBANK</span><span class="card-icon">✦</span></div>
    <div class="card-chip">◩</div>
    <div class="card-number">•••• &nbsp; •••• &nbsp; •••• &nbsp; 1024</div>
    <div class="card-bottom"><span>DEMO ACCOUNT</span><strong>MDL</strong></div>
  </div>
</section>
<section class="section">
  <div class="section-title"><div><div class="eyebrow">LIVE FROM POSTGRESQL</div><h2>Наш демо-банк в цифрах</h2></div></div>
  <div class="stats">
    <div class="stat"><span>Виртуальных счетов</span><strong><?= $accountsCount ?></strong></div>
    <div class="stat"><span>Операций в истории</span><strong><?= $operationsCount ?></strong></div>
    <div class="stat"><span>Категорий расходов</span><strong><?= count($categories) ?> показано</strong></div>
  </div>
</section>
<section class="section">
  <div class="section-title"><div class="eyebrow">CATEGORIES</div><h2>Категории операций</h2></div>
  <div class="category-grid">
    <?php foreach ($categories as $category): ?>
    <div class="category-card"><span class="category-icon">✳</span><h3><?= e($category['name']) ?></h3>
      <p><?= e($category['description'] ?: 'Без описания') ?></p></div>
    <?php endforeach; ?>
  </div>
</section>
<?php page_footer(); ?>
