<?php
/**
 * mailer.php - sends email through PHPMailer + SMTP (handout 6.4).
 * The SMTP password comes from config.php outside the web root.
 */
use PHPMailer\PHPMailer\PHPMailer;

function mailer_load(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $dir = __DIR__ . '/lib/PHPMailer/';
    require_once $dir . 'Exception.php';
    require_once $dir . 'PHPMailer.php';
    require_once $dir . 'SMTP.php';
    $loaded = true;
}

/** Returns true if the mail was handed to the SMTP server. Never shows SMTP errors to users. */
function send_mail(string $to, string $subject, string $html, string $text): bool
{
    mailer_load();
    $c = config()['smtp'];

    try {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host    = $c['host'];
        $m->Port    = (int)$c['port'];
        $m->CharSet = 'UTF-8';

        if (!empty($c['user'])) {
            $m->SMTPAuth = true;
            $m->Username = $c['user'];
            $m->Password = $c['pass'];
        } else {
            $m->SMTPAuth = false;
        }

        $secure = $c['secure'] ?? 'tls';
        if ($secure === 'tls') {
            $m->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($secure === 'ssl') {
            $m->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $m->SMTPSecure  = '';
            $m->SMTPAutoTLS = false;     // local inbox such as Mailpit
        }

        $from = !empty($c['user']) ? $c['user'] : 'no-reply@forgefitness.local';
        $m->setFrom($from, $c['from_name'] ?? config()['app_name']);
        $m->addAddress($to);
        $m->isHTML(true);
        $m->Subject = $subject;
        $m->Body    = $html;
        $m->AltBody = $text;
        $m->send();
        return true;
    } catch (Throwable $e) {
        error_log('Mail failed: ' . $e->getMessage());   // details go to the log, not the screen
        return false;
    }
}