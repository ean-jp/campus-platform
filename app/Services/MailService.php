<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Env;

/**
 * Builds the verification emails and hands them to Mailer::send().
 * How mail leaves the server (smtp / brevo / log) is set by MAIL_DRIVER in .env.
 *
 * Install once, from the project root:   composer require phpmailer/phpmailer
 *
 * .env keys:
 *   MAIL_HOST=smtp.gmail.com
 *   MAIL_PORT=587
 *   MAIL_ENCRYPTION=tls          tls = STARTTLS (port 587), ssl = SMTPS (port 465), none = no encryption
 *   MAIL_USER=yourname@gmail.com
 *   MAIL_PASS=abcdefghijklmnop   Gmail "app password", NOT your normal password
 *   MAIL_FROM=yourname@gmail.com Gmail only sends as the account it logs in with
 *   MAIL_FROM_NAME=Campus Platform
 *
 * With MAIL_HOST empty and APP_ENV=development, the code is written to the PHP
 * error log instead of being emailed (handy when offline). Once MAIL_HOST is set,
 * mail is always really sent, and any failure is written to the error log.
 */
final class MailService
{
    // Build the email that carries a 6-digit code and send it. $purpose picks the subject line.
    public static function sendCode(string $to, string $name, string $code, string $purpose): bool
    {
        $subjects = [
            'signup'         => 'Your Campus Platform verification code',
            'link_email'     => 'Confirm your Ashesi email',
            'password_reset' => 'Reset your Campus Platform password',
        ];
        $subject = $subjects[$purpose] ?? 'Your verification code';
        $minutes = VerificationService::TTL_MINUTES;

        $text = "Hi {$name},\n\nYour code is: {$code}\n\n"
              . "It expires in {$minutes} minutes. If you did not ask for it, ignore this email.\n";
        // htmlspecialchars stops a name like <script> from running inside the email (XSS)
        $html = '<p>Hi ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>'
              . '<p>Your code is: <strong style="font-size:20px;letter-spacing:3px">' . $code . '</strong></p>'
              . "<p>It expires in {$minutes} minutes. If you did not ask for it, ignore this email.</p>";

        // Development shortcut: SMTP chosen but no mail server set, so the code goes to the error log.
        if (Mailer::driver() === 'smtp'
            && trim((string) Env::get('MAIL_HOST', '')) === ''
            && Env::get('APP_ENV') === 'development') {
            error_log("[DEV MAIL] to={$to} purpose={$purpose} code={$code}");
            return true;
        }

        // normal case: really send it (Mailer picks smtp / brevo / log from .env)
        return Mailer::send($to, $name, $subject, $html, $text);
    }
}
