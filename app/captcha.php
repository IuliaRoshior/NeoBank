<?php
declare(strict_types=1);

/**
 * Создаёт одноразовую математическую CAPTCHA для формы входа или регистрации.
 * Ответ хранится только в серверной PHP-сессии.
 *
 * @param string $form Имя защищаемой формы (login или register).
 * @return void
 */
function captcha_generate(string $form): void
{
    $first = random_int(2, 9);
    $second = random_int(1, 9);
    $_SESSION['captcha_' . $form] = [
        'question' => $first . ' + ' . $second,
        'answer' => $first + $second,
        'created_at' => time(),
    ];
}

/**
 * Возвращает вопрос CAPTCHA; истёкшие задания обновляются.
 *
 * @param string $form Имя формы.
 * @return string Пример: «4 + 7».
 */
function captcha_question(string $form): string
{
    $challenge = $_SESSION['captcha_' . $form] ?? null;
    if (!is_array($challenge)
        || !isset($challenge['created_at'], $challenge['question'])
        || !is_int($challenge['created_at'])
        || time() - $challenge['created_at'] > 300
    ) {
        captcha_generate($form);
        $challenge = $_SESSION['captcha_' . $form];
    }
    return (string)$challenge['question'];
}

/**
 * Проверяет ответ на сервере и делает вопрос одноразовым.
 * После проверки всегда выдаётся новое задание.
 *
 * @param string $form Имя формы.
 * @param string $submitted Ответ пользователя.
 * @return bool Верный ли ответ на неистёкший вопрос.
 */
function captcha_verify(string $form, string $submitted): bool
{
    $challenge = $_SESSION['captcha_' . $form] ?? null;
    $valid = is_array($challenge)
        && isset($challenge['answer'], $challenge['created_at'])
        && is_int($challenge['answer'])
        && is_int($challenge['created_at'])
        && time() - $challenge['created_at'] <= 300
        && ctype_digit($submitted)
        && (int)$submitted === $challenge['answer'];

    captcha_generate($form);
    return $valid;
}

/**
 * Формирует доступное поле для прохождения CAPTCHA.
 *
 * @param string $form Имя формы.
 * @return string Безопасная HTML-разметка поля.
 */
function captcha_field(string $form): string
{
    $question = e(captcha_question($form));
    return '<div class="captcha-box">'
        . '<div class="captcha-head"><span class="captcha-tag">Проверка безопасности</span>'
        . '<span class="captcha-time">Действует 5 минут</span></div>'
        . '<label for="captcha-answer-' . e($form) . '">Сколько будет <strong>' . $question . '</strong>?</label>'
        . '<input id="captcha-answer-' . e($form) . '" name="captcha_answer" '
        . 'type="number" inputmode="numeric" min="0" max="99" '
        . 'required autocomplete="off" placeholder="Введите ответ">'
        . '<p class="captcha-note">Решите пример, чтобы подтвердить, что вы человек.</p>'
        . '</div>';
}
