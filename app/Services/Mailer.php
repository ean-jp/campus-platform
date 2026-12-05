<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Env;

/**
 * The one place the whole app sends email from.
 * Verification codes (MailService) and booking emails (BookingMailService)
 * both call Mailer::send(), so changing how mail leaves the server is a
 * .env change, not a code change.
 *
 * .env keys
 *   MAIL_DRIVER=smtp    smtp (default, PHPMailer, what you use on XAMPP)
 *                       brevo (HTTPS API, use this on free hosting that blocks SMTP)
 *                       log   (writes the email to the PHP error log, sends nothing)
 *   MAIL_FROM=...       sender address. For brevo it must be a sender verified in Brevo.
 *   MAIL_FROM_NAME=Campus Platform
 *
 *   BREVO_API_KEY=...   only for MAIL_DRIVER=brevo
 *
 *   MAIL_HOST / MAIL_PORT / MAIL_ENCRYPTION / MAIL_USER / MAIL_PASS   only for smtp
 *
 * send() never throws. It returns true/false, and Mailer::lastError() says why
 * the last send failed (used by public/test-mail.php).
 */
final class Mailer
{
    private static string $lastError = '';   // why the last send failed (shown on the test page)

    // Which way to send mail, from MAIL_DRIVER in .env. Unknown values fall back to smtp.
    public static function driver(): string
    {
        $d = strtolower(trim((string) Env::get('MAIL_DRIVER', 'smtp')));
        return in_array($d, ['smtp', 'brevo', 'log'], true) ? $d : 'smtp';
    }

    public static function lastError(): string
    {
        return self::$lastError;
    }

    // Send one email. Returns true/false and never throws, so a mail problem can't crash a request.
    public static function send(string $to, string $name, string $subject, string $html, string $text = ''): bool
    {
        self::$lastError = '';
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {   // check the address is a real email format first
            return self::fail('Invalid recipient address.');
        }
        // no plain-text version given: make one by removing the HTML tags
        if ($text === '') {
            $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        }

        try {
            // send using the chosen driver
            switch (self::driver()) {
                case 'brevo':
                    return self::viaBrevo($to, $name, $subject, $html, $text);
                case 'log':
                    error_log("[MAIL:log] to={$to} subject={$subject}\n{$text}");
                    return true;
                default:
                    return self::viaSmtp($to, $name, $subject, $html, $text);
            }
        } catch (\Throwable $e) {
            return self::fail($e->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Brevo: plain HTTPS (port 443), so free hosts that block SMTP still work
    // ------------------------------------------------------------------
    private static function viaBrevo(string $to, string $name, string $subject, string $html, string $text): bool
    {
        $key  = trim((string) Env::get('BREVO_API_KEY', ''));
        $from = trim((string) Env::get('MAIL_FROM', ''));
        if ($key === '' || $from === '') {
            return self::fail('Brevo is not configured: BREVO_API_KEY and MAIL_FROM are required.');
        }
        if (!function_exists('curl_init')) {
            return self::fail('The PHP cURL extension is not available on this host.');
        }

        // the email as JSON, in the shape Brevo's API expects
        $payload = [
            'sender'      => ['name' => (string) Env::get('MAIL_FROM_NAME', 'Campus Platform'), 'email' => $from],
            'to'          => [['email' => $to, 'name' => $name !== '' ? $name : $to]],
            'subject'     => $subject,
            'htmlContent' => $html,
            'textContent' => $text,
        ];

        // cURL = PHP's way to make an HTTPS request to another server (here: Brevo's API)
        $ch = curl_init((string) Env::get('BREVO_API_URL', 'https://api.brevo.com/v3/smtp/email'));
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'content-type: application/json',
                'api-key: ' . $key,   // secret key from .env proves it's us
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
        $body   = curl_exec($ch);   // send the request and get the reply
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);   // HTTP status of the reply (2xx = success)
        $err    = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return self::fail('Could not reach Brevo: ' . $err);
        }
        if ($status < 200 || $status >= 300) {
            return self::fail("Brevo returned HTTP {$status}: " . substr((string) $body, 0, 300));
        }
        return true;
    }

    // ------------------------------------------------------------------
    // SMTP via PHPMailer (local XAMPP + Gmail app password)
    // ------------------------------------------------------------------
    private static function viaSmtp(string $to, string $name, string $subject, string $html, string $text): bool
    {
        $host = trim((string) Env::get('MAIL_HOST', ''));
        $user = trim((string) Env::get('MAIL_USER', ''));
        $from = trim((string) Env::get('MAIL_FROM', '')) ?: $user;
        if ($host === '') {
            return self::fail('MAIL_HOST is not set, so no email was sent.');
        }
        if ($from === '') {
            $from = 'no-reply@campus-platform.test';
        }

        $base     = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
        // PHPMailer is installed with Composer; its autoloader lives in vendor/
        $autoload = $base . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            return self::fail('PHPMailer is not installed. Run "composer install" in ' . $base);
        }
        require_once $autoload;

        $encryption = strtolower(trim((string) Env::get('MAIL_ENCRYPTION', 'tls')));

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();   // send through an SMTP server (e.g. Gmail)
        $mail->Host    = $host;
        $mail->Port    = (int) Env::get('MAIL_PORT', '587');
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';

        // encrypt the connection: ssl = port 465, tls/STARTTLS = port 587
        if ($encryption === 'ssl' || $encryption === 'smtps') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'none' || $encryption === '') {
            $mail->SMTPSecure  = '';
            $mail->SMTPAutoTLS = false;
        } else {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }

        $mail->SMTPAuth = $user !== '';
        if ($mail->SMTPAuth) {
            $mail->Username = $user;
            $mail->Password = (string) Env::get('MAIL_PASS', '');   // password from .env (a Gmail app password), never in the code
        }

        $mail->setFrom($from, (string) Env::get('MAIL_FROM_NAME', 'Campus Platform'));
        $mail->addAddress($to, $name);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = $text;   // plain-text version for mail apps that do not show HTML
        $mail->send();
        return true;
    }

    // Remember the reason, log it for developers, and report failure.
    private static function fail(string $reason): bool
    {
        self::$lastError = $reason;
        error_log('Mailer (' . self::driver() . '): ' . $reason);
        return false;
    }
}
