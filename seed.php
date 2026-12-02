<?php
/**
 * seed.php - the security settings every student uses (handout section 2.3).
 * The instructor replaced the student-number formulas with these fixed values.
 */
function seed(): array
{
    static $s = null;
    if ($s !== null) {
        return $s;
    }

    $s = [
        'username_min'       => 6,
        'username_max'       => 20,
        'password_min'       => 8,
        'password_max'       => 64,
        'name_max'           => 50,
        'forgot_after'       => 2,     // failed log-ins before "Forgot Password?" appears
        'lock_tier1'         => 15,    // seconds, after 3 failed log-ins
        'lock_tier2'         => 30,    // seconds, after 3 more
        'lock_tier3'         => 60,    // seconds, after 3 more (and every 3 after that)
        'otp_minutes'        => 5,
        // Idle timeout = 15 minutes in total: 14 quiet minutes, then a 60-second countdown.
        'idle_seconds'       => 120,
        'idle_grace_seconds' => 60,
        'ip_block_threshold' => 15,    // failures in 10 minutes, any account
    ];
    return $s;
}

/** Question bank from handout section 5. Each user picks 3 DIFFERENT questions. */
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