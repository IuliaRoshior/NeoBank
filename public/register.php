<?php
declare(strict_types=1);

/**
 * NeoBank — регистрация пользователей.
 *
 * Файл: public/register.php
 *
 * Назначение:
 * Отображает форму регистрации и обрабатывает данные
 * нового пользователя на стороне PHP-сервера.
 *
 * Этапы регистрации:
 * 1. Проверка текущей авторизации.
 * 2. Получение данных методом POST.
 * 3. Проверка CSRF-токена и CAPTCHA.
 * 4. Серверная валидация имени, email и пароля.
 * 5. Хеширование пароля.
 * 6. Добавление пользователя в PostgreSQL.
 * 7. Автоматическое создание банковского счёта.
 * 8. Создание пользовательской сессии.
 *
 * Безопасность:
 * - проверка данных на сервере;
 * - подготовленные SQL-запросы PDO;
 * - хеширование паролей;
 * - транзакция PostgreSQL;
 * - защита CSRF;
 * - математическая CAPTCHA.
 */

// Подключение конфигурации и функций приложения.
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Проверка текущей авторизации.
 *
 * Если пользователь уже авторизован,
 * повторная регистрация не требуется.
 */
if (current_user()) {
    redirect('/dashboard.php');
}

// Начальные значения переменных формы.
$error = null;
$fullName = '';
$email = '';

/**
 * Обработка формы регистрации.
 *
 * Выполняется только после получения
 * HTTP-запроса методом POST.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Серверная проверка CSRF-токена.
    verify_post();

    /**
     * Проверка CAPTCHA.
     *
     * captcha_verify() получает идентификатор формы
     * и ответ пользователя.
     *
     * Возвращает true при успешной проверке,
     * иначе false.
     */
    $captchaValid = captcha_verify(
        'register',
        trim((string)($_POST['captcha_answer'] ?? ''))
    );

    /**
     * Получение данных из POST-запроса.
     *
     * trim() удаляет пробелы по краям строки.
     * strtolower() приводит email к нижнему регистру.
     * Отсутствующие значения заменяются пустой строкой.
     */
    $fullName = trim(
        (string)($_POST['full_name'] ?? '')
    );

    $email = strtolower(
        trim((string)($_POST['email'] ?? ''))
    );

    $password = (string)($_POST['password'] ?? '');

    /**
     * Проверка результата CAPTCHA.
     *
     * Если ответ неправильный или срок действия
     * истёк, регистрация не выполняется.
     */
    if (!$captchaValid) {

        $error = 'Неверный ответ CAPTCHA или время проверки истекло. Решите новый пример.';

    /**
     * Серверная валидация имени пользователя.
     *
     * Имя обязательно для заполнения.
     * Максимальная длина — 100 символов.
     */
    } elseif ($fullName === '' || text_length($fullName) > 100) {

        $error = 'Укажите имя длиной до 100 символов.';

    /**
     * Серверная валидация email.
     *
     * FILTER_VALIDATE_EMAIL проверяет формат адреса.
     * Максимальная длина — 254 символа.
     *
     * Проверка выполняется средствами PHP,
     * независимо от ограничений HTML-формы.
     */
    } elseif (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        text_length($email) > 254
    ) {

        $error = 'Введите корректный email.';

    /**
     * Проверка длины пароля.
     *
     * Допустимая длина — от 10 до 128 байтов.
     * strlen() возвращает длину строки в байтах.
     */
    } elseif (
        strlen($password) < 10 ||
        strlen($password) > 128
    ) {

        $error = 'Пароль должен содержать от 10 до 128 символов.';

    } else {

        /**
         * Получение подключения PDO к PostgreSQL.
         *
         * db() возвращает объект подключения,
         * используемый для выполнения SQL-запросов.
         */
        $pdo = db();

        try {

            /**
             * Начало транзакции базы данных.
             *
             * Регистрация пользователя и создание
             * его банковского счёта должны завершиться
             * совместно, без частичного сохранения.
             */
            $pdo->beginTransaction();

            /**
             * Подготовка SQL-запроса на создание пользователя.
             *
             * INSERT добавляет запись в таблицу users.
             * RETURNING id возвращает идентификатор
             * созданного пользователя.
             *
             * Знаки ? обозначают параметры запроса,
             * значения которых передаются через execute().
             */
            $stmt = $pdo->prepare(
                'INSERT INTO users (full_name, email, password_hash, role)
                 VALUES (?, ?, ?, ?) RETURNING id'
            );

            /**
             * Выполнение INSERT.
             *
             * password_hash() создаёт хеш пароля.
             * При обычной регистрации назначается роль USER.
             */
            $stmt->execute([
                $fullName,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                'USER'
            ]);

            /**
             * Получение идентификатора пользователя.
             *
             * fetchColumn() возвращает значение
             * первого столбца результата RETURNING id.
             */
            $userId = (int)$stmt->fetchColumn();

            /**
             * Генерация номера виртуального счёта.
             *
             * random_bytes(10) создаёт 10 случайных байтов.
             * bin2hex() переводит их в шестнадцатеричную строку.
             * strtoupper() переводит буквы в верхний регистр.
             *
             * Пользователь не может самостоятельно указать
             * идентификатор владельца создаваемого счёта.
             */
            $accountNumber = 'NB' . strtoupper(
                bin2hex(random_bytes(10))
            );

            /**
             * Создание банковского счёта пользователя.
             *
             * Новый счёт связывается с пользователем
             * через внешний ключ accounts.user_id.
             */
            $stmt = $pdo->prepare(
                'INSERT INTO accounts (user_id, account_number)
                 VALUES (?, ?)'
            );

            $stmt->execute([
                $userId,
                $accountNumber
            ]);

            /**
             * Подтверждение транзакции.
             *
             * commit() сохраняет создание пользователя
             * и его банковского счёта.
             */
            $pdo->commit();

            /**
             * Автоматическая авторизация пользователя.
             *
             * login_user() создаёт авторизованную
             * пользовательскую сессию.
             */
            login_user($userId);

            // Переход в личный кабинет.
            redirect('/dashboard.php');

        /**
         * Обработка ошибки PostgreSQL.
         *
         * При ошибке транзакция отменяется.
         * Пользователь и его счёт не должны
         * остаться частично созданными.
         */
        } catch (PDOException $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Техническая ошибка записывается в журнал.
            error_log($exception->getMessage());

            /**
             * Код SQLSTATE 23505 обозначает
             * нарушение ограничения UNIQUE.
             *
             * В остальных случаях выводится
             * общее сообщение об ошибке.
             */
            $error = $exception->getCode() === '23505'
                ? 'Пользователь с таким email уже зарегистрирован.'
                : 'Не удалось создать учётную запись. Повторите попытку.';
        }
    }
}

// Формирование верхней части страницы.
page_header('Регистрация');
?>

<!-- Основной блок страницы регистрации. -->
<section class="auth-layout">

 <!-- Информационная часть страницы. -->
 <div class="auth-panel">
  <div class="eyebrow">JOIN NEOBANK</div>
  <h1>Начни с чистого счёта</h1>
 </div>

 <!-- Форма регистрации пользователя. -->
 <div class="panel auth-form">

  <h2>Регистрация</h2>

  <!-- Вывод сообщения о серверной ошибке. -->
  <?php if ($error): ?>
   <p class="error" role="alert">
    <?= e($error) ?>
   </p>
  <?php endif; ?>

  <!--
   Форма отправляет данные методом POST.
   PHP обрабатывает их в текущем файле.
  -->
  <form method="post" action="/register.php">

    <!-- Генерация скрытого CSRF-токена. -->
    <?= csrf_field() ?>

    <!--
     Поле имени и фамилии.

     required и maxlength выполняют первоначальную
     проверку в браузере.
    -->
    <label>Имя и фамилия
     <input
         type="text"
         name="full_name"
         maxlength="100"
         required
         autocomplete="name"
         value="<?= e($fullName) ?>"
     >
    </label>

    <!-- Поле электронной почты. -->
    <label>Email
     <input
         type="email"
         name="email"
         maxlength="254"
         required
         autocomplete="email"
         value="<?= e($email) ?>"
     >
    </label>

    <!--
     Поле пароля.

     type="password" скрывает вводимые символы.
     minlength и maxlength задают ограничения браузера.
     Пароль не возвращается в HTML после ошибки.
    -->
    <label>Пароль
     <input
         type="password"
         name="password"
         minlength="10"
         maxlength="128"
         required
         autocomplete="new-password"
     >
    </label>

    <!-- Математическая CAPTCHA для регистрации. -->
    <?= captcha_field('register') ?>

    <!-- Отправка формы на сервер. -->
    <button type="submit" class="button wide">
     Создать аккаунт
    </button>

  </form>

  <!-- Ссылка на страницу авторизации. -->
  <p class="helper">
   Есть аккаунт?
   <a href="/login.php">Войти</a>
  </p>

 </div>
</section>

<?php
// Формирование нижней части HTML-страницы.
page_footer();
?>
