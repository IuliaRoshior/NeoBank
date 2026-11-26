<?php
declare(strict_types=1);

/**
 * NeoBank — создание финансовой операции.
 *
 * Файл: public/operation.php
 *
 * Назначение:
 * Отображение формы создания финансовой операции
 * и обработка данных, отправленных пользователем.
 *
 * Поддерживаемые операции:
 * - INCOME   — поступление средств;
 * - EXPENSE  — расход средств;
 * - TRANSFER — перевод между счетами.
 *
 * Основные этапы:
 * 1. Проверка авторизации пользователя.
 * 2. Получение счетов и категорий из PostgreSQL.
 * 3. Получение данных формы методом POST.
 * 4. Проверка CSRF-токена.
 * 5. Передача данных функции create_transaction().
 * 6. Обработка результата или исключения.
 * 7. Отображение формы и сообщений об ошибках.
 *
 * Серверная проверка финансовых данных выполняется
 * в функции create_transaction() из app/finance.php.
 */

// Подключение основных модулей приложения.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Проверка авторизации.
 *
 * require_login() разрешает доступ только
 * авторизованным пользователям и возвращает
 * данные текущего пользователя.
 */
$user = require_login();

/**
 * Получение банковских счетов пользователя.
 *
 * Идентификатор пользователя преобразуется в int.
 * Функция user_accounts() возвращает счета
 * и рассчитанные остатки средств.
 */
$accounts = user_accounts((int)$user['id']);

/**
 * Получение категорий финансовых операций.
 *
 * SELECT извлекает идентификаторы и названия
 * категорий из PostgreSQL.
 *
 * fetchAll() возвращает строки результата
 * для формирования выпадающего списка.
 */
$categories = db()->query(
    'SELECT id, name FROM categories ORDER BY name'
)->fetchAll();

// Переменная для сообщения об ошибке.
$error = null;

/**
 * Начальные значения полей формы.
 *
 * Массив $old используется для заполнения формы.
 * После ошибки ранее введённые пользователем
 * значения сохраняются на странице.
 */
$old = [
    'transaction_type' => 'EXPENSE',
    'account_id' => '',
    'recipient_number' => '',
    'category_id' => '',
    'amount' => '',
    'operation_date' => date('Y-m-d'),
    'description' => '',
    'confirmed' => '',
];

/**
 * Обработка HTTP POST-запроса.
 *
 * Код выполняется после отправки формы
 * пользователем методом POST.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Серверная проверка CSRF-токена.
    verify_post();

    /**
     * Получение значений отправленных полей.
     *
     * array_keys($old) возвращает имена полей.
     * foreach последовательно обрабатывает их.
     *
     * is_string() проверяет тип полученного значения.
     * Если значение отсутствует или не является
     * строкой, используется пустая строка.
     */
    foreach (array_keys($old) as $name) {
        $old[$name] = is_string($_POST[$name] ?? null)
            ? $_POST[$name]
            : '';
    }

    try {

        /**
         * Создание финансовой операции.
         *
         * create_transaction() получает:
         * - идентификатор текущего пользователя;
         * - массив данных финансовой операции.
         *
         * Функция проверяет корректность данных,
         * права пользователя на выбранный счёт,
         * допустимость операции и наличие средств.
         *
         * После успешных проверок создаётся
         * соответствующая запись в PostgreSQL.
         */
        create_transaction((int)$user['id'], $old);

        // Сообщение об успешном сохранении операции.
        flash('Операция успешно сохранена.');

        /**
         * Перенаправление в личный кабинет.
         *
         * После успешного POST-запроса пользователь
         * возвращается на dashboard.php.
         */
        redirect('/dashboard.php');

    /**
     * Обработка ошибок предметной области.
     *
     * DomainException возникает, если операция
     * нарушает установленные правила:
     * например, некорректная сумма или
     * недостаточный остаток средств.
     */
    } catch (DomainException $exception) {

        $error = $exception->getMessage();

    /**
     * Обработка ошибок базы данных.
     *
     * PDOException возникает при ошибке
     * взаимодействия с PostgreSQL.
     *
     * Подробности записываются в журнал сервера.
     * Пользователю показывается общее сообщение
     * без раскрытия внутренних деталей системы.
     */
    } catch (PDOException $exception) {

        error_log($exception->getMessage());

        $error = 'Не удалось сохранить операцию. Повторите попытку.';
    }
}

// Формирование верхней части HTML-страницы.
page_header('Новая операция', $user);
?>

<!-- Заголовок страницы создания операции. -->
<div class="page-heading">
 <div>
  <div class="eyebrow">NEW TRANSACTION</div>
  <h1>Новая операция</h1>
  <p>Вводи только учебные суммы. Все поля проверяются в браузере и на сервере.</p>
 </div>
</div>

<div class="form-panel panel">

<!-- Вывод сообщения о серверной ошибке. -->
<?php if ($error): ?>
 <p class="error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<!--
 Форма финансовой операции.

 method="post" — отправка данных HTTP-методом POST.
 action="/operation.php" — адрес PHP-обработчика.

 data-transaction-form используется клиентским
 JavaScript для управления поведением формы.
-->
<form method="post" action="/operation.php" data-transaction-form>

 <!-- Добавление скрытого CSRF-токена. -->
 <?= csrf_field() ?>

 <div class="form-grid">

  <!-- Выбор типа финансовой операции. -->
  <label>Тип операции
   <select name="transaction_type" required data-type-select>

    <?php
    // Формирование вариантов INCOME, EXPENSE и TRANSFER.
    foreach (
        [
            'INCOME' => 'Пополнение',
            'EXPENSE' => 'Расход',
            'TRANSFER' => 'Перевод'
        ] as $value => $label
    ):
    ?>

    <option
        value="<?= e($value) ?>"
        <?= $old['transaction_type'] === $value ? 'selected' : '' ?>
    >
        <?= e($label) ?>
    </option>

    <?php endforeach; ?>

   </select>
  </label>

  <!--
   Выбор собственного банковского счёта.

   В список включаются только ACTIVE-счета.
   Номер счёта и рассчитанный баланс отображаются
   пользователю перед созданием операции.
  -->
  <label>Мой счёт
   <select name="account_id" required>

    <option value="">Выбери счёт</option>

    <?php foreach ($accounts as $account):
        if ($account['status'] !== 'ACTIVE') continue;
    ?>

    <option
        value="<?= (int)$account['id'] ?>"
        <?= $old['account_id'] === (string)$account['id'] ? 'selected' : '' ?>
    >
        <?= e($account['account_number']) ?>
        (<?= e(show_money($account['balance_cents'])) ?>)
    </option>

    <?php endforeach; ?>

   </select>
  </label>

  <!--
   Номер счёта получателя.

   Поле предназначено для операции TRANSFER.
   Его отображением управляет клиентский скрипт,
   а корректность значения проверяется на сервере.
  -->
  <label class="recipient-field">
   Номер счёта получателя (только для перевода)

   <input
       type="text"
       name="recipient_number"
       maxlength="24"
       placeholder="NB-MDL-1003"
       value="<?= e($old['recipient_number']) ?>"
       data-recipient
   >
  </label>

  <!--
   Выбор категории операции.

   Список формируется по данным таблицы categories.
   В запрос передаётся category_id, а не название.
  -->
  <label>Категория
   <select name="category_id" required>

    <option value="">Выбери категорию</option>

    <?php foreach ($categories as $category): ?>

    <option
        value="<?= (int)$category['id'] ?>"
        <?= $old['category_id'] === (string)$category['id'] ? 'selected' : '' ?>
    >
        <?= e($category['name']) ?>
    </option>

    <?php endforeach; ?>

   </select>
  </label>

  <!--
   Сумма операции.

   Атрибуты min, max и step задают ограничения
   на стороне браузера.
   Независимая серверная проверка выполняется
   в create_transaction().
  -->
  <label>Сумма (MDL)
   <input
       type="number"
       name="amount"
       min="0.01"
       max="999999999999.99"
       step="0.01"
       required
       value="<?= e($old['amount']) ?>"
       placeholder="250.00"
   >
  </label>

  <!--
   Дата финансовой операции.

   По умолчанию устанавливается текущая дата.
   max ограничивает выбор будущей даты в браузере.
  -->
  <label>Дата
   <input
       type="date"
       name="operation_date"
       max="<?= e(date('Y-m-d')) ?>"
       required
       value="<?= e($old['operation_date']) ?>"
   >
  </label>

 </div>

 <!--
  Необязательное описание операции.

  Допустимая длина — не более 255 символов.
  e() экранирует специальные HTML-символы.
 -->
 <label>Описание (необязательно)
  <textarea
      name="description"
      maxlength="255"
      rows="3"
      placeholder="Например, оплата продуктов"
  ><?= e($old['description']) ?></textarea>
 </label>

 <!--
  Подтверждение выполнения операции.

  Значение confirmed передаётся серверу.
  Его проверка не должна зависеть только
  от HTML-атрибута required.
 -->
 <label class="check-row">
  <input
      type="checkbox"
      name="confirmed"
      value="1"
      required
      <?= $old['confirmed'] === '1' ? 'checked' : '' ?>
  >
  Подтверждаю выполнение виртуальной операции.
 </label>

 <!-- Отправка формы методом POST. -->
 <button type="submit" class="button">
  Сохранить операцию
 </button>

</form>
</div>

<?php
// Формирование нижней части HTML-страницы.
page_footer();
?>
