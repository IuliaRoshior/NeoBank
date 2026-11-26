<?php
declare(strict_types=1);

/**
 * NeoBank — личный кабинет пользователя.
 *
 * Файл: public/dashboard.php
 *
 * Назначение:
 * Отображение финансовой информации авторизованного
 * пользователя: банковских счетов, общего баланса
 * и последних восьми операций.
 *
 * Основные действия:
 * 1. Проверка авторизации пользователя.
 * 2. Получение принадлежащих ему счетов.
 * 3. Расчёт суммарного баланса.
 * 4. Получение последних операций из PostgreSQL.
 * 5. Определение направления каждой операции.
 * 6. Отображение финансовых данных в HTML.
 *
 * Безопасность:
 * - доступ только после авторизации;
 * - фильтрация операций по ID пользователя;
 * - параметризованный SQL-запрос через PDO;
 * - экранирование данных перед выводом в HTML.
 */

// Подключение основных функций приложения.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Проверка авторизации пользователя.
 *
 * require_login() разрешает доступ к личному
 * кабинету только авторизованным пользователям.
 *
 * Возвращает данные текущего пользователя,
 * включая его идентификатор и имя.
 */
$user = require_login();

/**
 * Получение банковских счетов пользователя.
 *
 * user_accounts() получает ID пользователя
 * и возвращает его счета с рассчитанными балансами.
 */
$accounts = user_accounts((int)$user['id']);

/**
 * Расчёт общего баланса пользователя.
 *
 * array_column() извлекает из массива счетов
 * все значения поля balance_cents.
 *
 * array_sum() суммирует полученные значения.
 *
 * Баланс рассчитывается в минимальных денежных
 * единицах — банах, чтобы избежать ошибок
 * вычислений с числами с плавающей точкой.
 */
$totalCents = array_sum(
    array_column($accounts, 'balance_cents')
);

/**
 * Подготовка SQL-запроса последних операций.
 *
 * Из таблицы transactions выбираются:
 * - идентификатор операции;
 * - дата и тип операции;
 * - сумма и описание;
 * - номера счетов отправителя и получателя;
 * - идентификаторы владельцев счетов;
 * - название категории.
 *
 * Для объединения таблиц используются JOIN.
 *
 * LEFT JOIN позволяет получить операции,
 * даже если один из счетов не указан.
 *
 * JOIN categories добавляет название категории.
 *
 * WHERE ограничивает выборку операциями,
 * в которых пользователь является отправителем
 * или получателем.
 *
 * ORDER BY сортирует операции от новых к старым.
 * LIMIT 8 ограничивает количество записей.
 */
$recent = db()->prepare(
    'SELECT t.id, t.operation_date, t.transaction_type, t.amount, t.description,
            s.account_number AS source_number, d.account_number AS target_number,
            s.user_id AS source_user, d.user_id AS target_user, c.name AS category
     FROM transactions t
     LEFT JOIN accounts s ON s.id = t.from_account_id
     LEFT JOIN accounts d ON d.id = t.to_account_id
     JOIN categories c ON c.id = t.category_id
     WHERE s.user_id = ? OR d.user_id = ?
     ORDER BY t.operation_date DESC, t.id DESC LIMIT 8'
);

/**
 * Выполнение подготовленного SQL-запроса.
 *
 * Оба параметра получают ID текущего пользователя.
 *
 * Первый параметр проверяет отправителя,
 * второй — получателя финансовой операции.
 */
$recent->execute([
    $user['id'],
    $user['id']
]);

/**
 * Получение результатов SQL-запроса.
 *
 * fetchAll() возвращает массив строк
 * с информацией о последних операциях.
 */
$transactions = $recent->fetchAll();

// Формирование верхней части личного кабинета.
page_header('Личный кабинет', $user);
?>

<!-- Заголовок личного кабинета. -->
<div class="page-heading">
  <div>
    <div class="eyebrow">OVERVIEW</div>

    <!-- e() экранирует имя пользователя для безопасного вывода. -->
    <h1>Привет, <?= e($user['full_name']) ?></h1>

    <p>Вот что происходит с твоими виртуальными счетами.</p>
  </div>

  <!-- Ссылка на форму создания финансовой операции. -->
  <a class="button" href="/operation.php">+ Новая операция</a>
</div>

<div class="dashboard-grid">

  <!-- Панель общего баланса пользователя. -->
  <section class="balance-panel">

    <span>Общий баланс</span>

    <!--
     show_money() форматирует сумму для отображения.
     Значение передаётся в минимальных денежных единицах.
    -->
    <h2><?= e(show_money((int)$totalCents)) ?></h2>

    <p>Все активные и заблокированные счета · учебная валюта</p>

    <div class="balance-decoration"></div>
  </section>

  <!-- Список банковских счетов пользователя. -->
  <section class="panel">

    <h2>Мои счета</h2>

    <!-- Сообщение при отсутствии банковских счетов. -->
    <?php if (!$accounts): ?>
      <p>Пока нет открытых счетов.</p>
    <?php endif; ?>

    <!--
     foreach перебирает счета текущего пользователя.

     Для каждого счёта отображаются:
     - номер;
     - статус;
     - валюта;
     - текущий баланс.
    -->
    <?php foreach ($accounts as $account): ?>

      <div class="account-row">

        <div>
          <strong><?= e($account['account_number']) ?></strong>

          <small>
            <?= e($account['status']) ?>
            ·
            <?= e($account['currency']) ?>
          </small>
        </div>

        <strong>
          <?= e(show_money($account['balance_cents'])) ?>
        </strong>

      </div>

    <?php endforeach; ?>

  </section>
</div>

<!-- Таблица последних финансовых операций. -->
<section class="panel section">

  <div class="section-title">

    <h2>Последние операции</h2>

    <!-- Переход к полной истории операций. -->
    <a href="/history.php">Вся история →</a>

  </div>

  <div class="table-wrap">
    <table>

      <thead>
        <tr>
          <th>Дата</th>
          <th>Тип</th>
          <th>Категория</th>
          <th>Описание</th>
          <th>Сумма</th>
        </tr>
      </thead>

      <tbody>

      <?php
      /**
       * Обработка полученных финансовых операций.
       *
       * Для каждой операции определяется,
       * является ли пользователь отправителем
       * или получателем средств.
       */
      foreach ($transactions as $transaction):

          /**
           * Проверка исходящего направления.
           *
           * $outgoing = true, если пользователь
           * является владельцем счёта отправителя.
           */
          $outgoing =
              $transaction['source_user'] !== null &&
              (int)$transaction['source_user'] === (int)$user['id'];

          /**
           * Проверка входящего направления.
           *
           * $incoming = true, если пользователь
           * является владельцем счёта получателя.
           */
          $incoming =
              $transaction['target_user'] !== null &&
              (int)$transaction['target_user'] === (int)$user['id'];

          /**
           * Выбор знака отображаемой операции.
           *
           * −  — исходящая операция;
           * +  — входящая операция;
           * ↔  — операция между собственными счетами
           *      или случай без однозначного направления.
           */
          $sign = $outgoing && !$incoming
              ? '−'
              : ($incoming && !$outgoing ? '+' : '↔');
      ?>

        <!-- Строка таблицы с данными операции. -->
        <tr>

          <td><?= e($transaction['operation_date']) ?></td>

          <td><?= e($transaction['transaction_type']) ?></td>

          <td><?= e($transaction['category']) ?></td>

          <td><?= e($transaction['description'] ?? '—') ?></td>

          <td>
            <strong>
              <?=
                  e(
                      $sign . ' ' .
                      show_money(
                          money_to_cents($transaction['amount'])
                      )
                  )
              ?>
            </strong>
          </td>

        </tr>

      <?php endforeach; ?>

      <!-- Сообщение, если пользователь не имеет операций. -->
      <?php if (!$transactions): ?>
        <tr>
          <td colspan="5">Операций пока нет.</td>
        </tr>
      <?php endif; ?>

      </tbody>
    </table>
  </div>
</section>

<?php
// Формирование нижней части HTML-страницы.
page_footer();
?>
