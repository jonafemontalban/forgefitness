<?php
/**
 * seed.php - every seeded limit in one place (handout section 2.2).
 *
 * Change ONLY D1 and D2 below: the last two digits of YOUR student number.
 * Example: 2410-0897  ->  D1 = 9, D2 = 7
 */
function seed(): array
{
    static $s = null;
    if ($s !== null) {
        return $s;
    }

    $d1 = 9;   // second-to-last digit  <-- CHANGE ME
    $d2 = 7;   // last digit            <-- CHANGE ME

    $s = [
        'username_min'       => 6 + ($d1 % 3),
        'username_max'       => 16 + ($d2 % 5),
        'password_min'       => 8 + ($d2 % 4),
        'password_max'       => 64,
        'name_max'           => 20 + $d2,
        'forgot_after'       => 2 + ($d1 % 2),
        'lock_tier1'         => 15 + $d1,
        'lock_tier2'         => 30 + (2 * $d1),
        'lock_tier3'         => 60 + (4 * $d1),
        'otp_minutes'        => 3 + ($d2 % 3),
        'idle_seconds'       => 60,
        'idle_grace_seconds' => 15, 
        'ip_block_threshold' => 8 + $d2,
        'auth_questions'     => [
            ($d2 % 8) + 1,
            (($d2 + 3) % 8) + 1,
            (($d2 + 5) % 8) + 1,
        ],
    ];
    return $s;
}

/** Question bank from handout section 5. */
function auth_question_bank(): array
{
    return [
        1 => 'What was the name of your first pet?',
        2 => 'Who was your best friend in elementary school?',
        3 => 'Who was your favorite teacher in high school?',
        4 => "What is your mother's maiden first name?",
        5 => 'What street did you live on in Grade 1?',
        6 => 'What was the first song you learned by heart?',
        7 => 'What was the name of your elementary school?',
        8 => 'What dish did you cook for the first time?',
    ];
}