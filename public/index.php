<?php
declare(strict_types=1);

/**
 * NeoBank — главная страница веб-приложения.
 *
 * Файл: public/index.php
 *
 * Назначение:
 * Отображает общую информацию о NeoBank,
 * статистику виртуальных счетов и операций,
 * а также категории финансовых операций.
 *
 * Данные загружаются непосредственно из PostgreSQL
 * при каждом открытии страницы.
 *
 * Страница доступна всем посетителям,
 * включая неавторизованных пользователей.
 */

// Подключение основных функций и конфигурации приложения.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Получение количества виртуальных счетов.
 *
 * SELECT COUNT(*) подсчитывает записи в таблице accounts.
 * db() возвращает соединение PDO с PostgreSQL.
 * query() выполняет SQL-запрос.
 * fetchColumn() возвращает значение первого столбца.
 *
 * Результат преобразуется в целое число (int).
 */
$accountsCount = (int)db()->query(
    'SELECT COUNT(*) FROM accounts'
)->fetchColumn();

/**
 * Получение общего количества финансовых операций.
 *
 * COUNT(*) подсчитывает строки таблицы transactions.
 * Значение выводится в статистике главной страницы.
 */
$operationsCount = (int)db()->query(
    'SELECT COUNT(*) FROM transactions'
)->fetchColumn();

/**
 * Получение списка категорий операций.
 *
 * SELECT выбирает название и описание категории.
 * FROM указывает таблицу categories.
 * ORDER BY name сортирует категории по названию.
 * LIMIT 5 ограничивает количество результатов.
 *
 * fetchAll() возвращает массив строк.
 */
$categories = db()->query(
    'SELECT name, description
     FROM categories
     ORDER BY name
     LIMIT 5'
)->fetchAll();

/**
 * Формирование верхней части страницы.
 *
 * page_header() отображает общий заголовок сайта.
 * current_user() передаёт данные текущего пользователя
 * или null, если посетитель не авторизован.
 */
page_header('Добро пожаловать', current_user());
?>

<!-- Главный информационный блок приложения. -->
<section class="hero">

  <div class="hero-text">
    <div class="eyebrow">BANKING, MADE SIMPLE</div>

    <h1>Финансы под<br><em>твоим контролем.</em></h1>

    <p>Создавай виртуальные счета, отслеживай операции и переводи учебные средства. Никаких реальных платежей.</p>

    <!-- Ссылки на регистрацию и авторизацию. -->
    <div class="actions">
      <a class="button" href="/register.php">Создать аккаунт</a>
      <a class="button button-outline" href="/login.php">Войти</a>
    </div>
  </div>

  <!-- Декоративная виртуальная банковская карта. -->
  <div class="hero-card" aria-label="Пример виртуальной карты">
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
 Блок статистики.

 Значения рассчитываются на сервере PHP
 на основе результатов SQL-запросов.
-->
<section class="section">

  <div class="section-title">
    <div>
      <div class="eyebrow">LIVE FROM POSTGRESQL</div>
      <h2>Наш демо-банк в цифрах</h2>
    </div>
  </div>

  <div class="stats">

    <!-- Количество банковских счетов. -->
    <div class="stat">
      <span>Виртуальных счетов</span>
      <strong><?= $accountsCount ?></strong>
    </div>

    <!-- Количество операций в базе данных. -->
    <div class="stat">
      <span>Операций в истории</span>
      <strong><?= $operationsCount ?></strong>
    </div>

    <!-- Количество отображаемых категорий (максимум 5). -->
    <div class="stat">
      <span>Категорий расходов</span>
      <strong><?= count($categories) ?> показано</strong>
    </div>

  </div>

</section>

<!-- Категории финансовых операций. -->
<section class="section">

  <div class="section-title">
    <div class="eyebrow">CATEGORIES</div>
    <h2>Категории операций</h2>
  </div>

  <div class="category-grid">

    <!--
     foreach перебирает категории, полученные из PostgreSQL.
     Для каждой категории создаётся отдельная HTML-карточка.
    -->
    <?php foreach ($categories as $category): ?>

      <div class="category-card">

        <span class="category-icon">✳</span>

        <!--
         e() экранирует специальные HTML-символы,
         защищая страницу от внедрения HTML-кода.
        -->
        <h3><?= e($category['name']) ?></h3>

        <!-- Если описание отсутствует, выводится текст по умолчанию. -->
        <p><?= e($category['description'] ?: 'Без описания') ?></p>

      </div>

    <?php endforeach; ?>

  </div>

</section>

<?php
// Формирование общей нижней части страницы.
page_footer();
?>
