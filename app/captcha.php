<?php
declare(strict_types=1);

/**
 * Generates a one-time mathematical CAPTCHA for the login or registration form.
 * The answer is stored only in the server-side PHP session.
 *
 * @param string $form Name of the protected form (login or register).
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
 * Returns the CAPTCHA question; expired challenges are regenerated.
 *
 * @param string $form Form name.
 * @return string Example: "4 + 7".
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
 * Verifies the answer on the server and makes the question single-use.
 * A new challenge is always generated after verification.
 *
 * @param string $form Form name.
 * @param string $submitted User's answer.
 * @return bool Whether the answer to an unexpired question is correct.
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
 * Generates an accessible CAPTCHA input field.
 *
 * @param string $form Form name.
 * @return string Safe HTML markup for the field.
 */
function captcha_field(string $form): string
{
    $question = e(captcha_question($form));
    return '<div class="captcha-box">'
        . '<div class="captcha-head"><span class="captcha-tag">Security Check</span>'
        . '<span class="captcha-time">Valid for 5 minutes</span></div>'
        . '<label for="captcha-answer-' . e($form) . '">What is <strong>' . $question . '</strong>?</label>'
        . '<input id="captcha-answer-' . e($form) . '" name="captcha_answer" '
        . 'type="number" inputmode="numeric" min="0" max="99" '
        . 'required autocomplete="off" placeholder="Enter your answer">'
        . '<p class="captcha-note">Solve the equation to confirm that you are human.</p>'
        . '</div>';
}