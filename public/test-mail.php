<?php
/**
 * TEMPORARY: sends one test email through the real Mailer so you can see whether
 * email works on the live host. Delete this file when the test is done.
 *
 * .env needs:  TEST_MAIL_KEY=some-long-random-string
 * Open:        https://your-site/test-mail.php?key=THAT_STRING&to=you@gmail.com
 */
declare(strict_types=1);

use App\Core\Env;
use App\Services\Mailer;

define('BASE_PATH', dirname(__DIR__));

spl_autoload_register(function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

Env::load(BASE_PATH . '/.env');
header('Content-Type: text/plain; charset=utf-8');

$secret = (string) Env::get('TEST_MAIL_KEY', '');
$given  = (string) ($_GET['key'] ?? '');
if ($secret === '' || !hash_equals($secret, $given)) {
    http_response_code(404);
    exit('Not found.');
}

$to = filter_var($_GET['to'] ?? '', FILTER_VALIDATE_EMAIL);
if (!$to) {
    exit("Add &to=valid@email.com to the address.\n");
}

echo 'Driver: ' . Mailer::driver() . "\n";
$ok = Mailer::send(
    $to,
    '',
    'Campus Platform test email',
    '<p>If you can read this, email sending works on this host.</p><p>Sample code: <strong>123456</strong></p>'
);

echo $ok
    ? "SENT to {$to}. Check the inbox and the spam folder.\n"
    : "FAILED: " . Mailer::lastError() . "\n";
echo "\nDelete public/test-mail.php when you are done.\n";
