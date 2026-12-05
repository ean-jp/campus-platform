<?php
declare(strict_types=1);

namespace App\Core;

require_once __DIR__ . '/Session.php';

/**
 * CSRF protection for state-changing API calls (POST/PATCH/DELETE).
 *
 * The token lives in the session. The browser gets it from
 * GET /api/v1/auth/csrf and sends it back in the X-CSRF-Token header
 * (or a "csrf_token" field in the body).
 *
 * To switch it off while testing with Postman, put CSRF_ENFORCE=0 in .env.
 */
// CSRF (Cross-Site Request Forgery): an evil website makes YOUR logged-in browser send a request to our site.
// The browser sends our cookie automatically, but the evil site cannot read our secret token,
// so a request without the right token is refused.
final class Csrf
{
    private const KEY = 'csrf_token';   // name of the token inside $_SESSION

    // Return this session's CSRF token, making a new random one if there is none yet.
    public static function token(): string
    {
        \Session::start();
        if (empty($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));   // 32 random bytes -> 64 hex characters; impossible to guess
        }
        return $_SESSION[self::KEY];
    }

    // True when the request carries the same token we stored in the session.
    public static function verify(array $body = []): bool
    {
        if ((string) Env::get('CSRF_ENFORCE', '1') === '0') {   // only for testing with tools like Postman
            return true;
        }
        \Session::start();
        $expected = $_SESSION[self::KEY] ?? '';                                    // the token we gave this browser
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['csrf_token'] ?? '');     // the token the request sent (header first, then body)
        // hash_equals compares in constant time, so attackers can't guess the token letter by letter from timing
        return $expected !== '' && is_string($sent) && hash_equals($expected, $sent);
    }
}
