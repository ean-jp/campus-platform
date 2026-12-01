<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\User;

/**
 * "Remember me": stay logged in after the browser is closed.
 *
 * How it works:
 *  - At login (box ticked) we make a random 32-byte token (64 hex characters).
 *  - The browser gets a cookie  remember_me = "<user id>.<token>"  for 30 days.
 *  - The database keeps ONLY the SHA-256 hash of the token (users.remember_token_hash),
 *    so a leaked database cannot be used to log in. The password is never stored in a cookie.
 *  - When a request has no session, Session::user() calls restore(): if the cookie token
 *    matches the stored hash, the user is logged in again (with a new session ID).
 *  - Logout and a password reset delete the stored hash, which kills every remembered cookie.
 *
 * Limit: users.remember_token_hash holds ONE token per user, so "remember me" on a
 * second device replaces the first device's token (that device just logs in normally).
 */
final class RememberMeService
{
    public const COOKIE_NAME = 'remember_me';
    public const LIFETIME    = 60 * 60 * 24 * 30; // 30 days

    /** Make a token, store its hash, and send the cookie. Call right after a successful login. */
    public static function issue(int $userId): void
    {
        $token = bin2hex(random_bytes(32));
        User::setRememberTokenHash($userId, hash('sha256', $token));
        self::setCookie($userId . '.' . $token, time() + self::LIFETIME);
    }

    /**
     * Check the cookie. Returns the array Session::login() expects, or null.
     * A bad, stale or forged cookie is deleted so we do not look it up again.
     */
    public static function restore(): ?array
    {
        $raw = $_COOKIE[self::COOKIE_NAME] ?? '';
        if (!is_string($raw) || !preg_match('/^([0-9]{1,10})\.([a-f0-9]{64})$/', $raw, $m)) {
            if ($raw !== '') {
                self::clearCookie();
            }
            return null;
        }

        $row = User::findById((int) $m[1]);
        $stored = $row['remember_token_hash'] ?? null;

        if (!$row
            || $row['status'] !== 'active'
            || $row['email_verified_at'] === null
            || !is_string($stored) || $stored === ''
            || !hash_equals($stored, hash('sha256', $m[2]))) {
            self::clearCookie();
            return null;
        }

        return User::toSession($row);
    }

    /**
     * Log out everywhere this user was remembered: delete the stored hash and the cookie.
     * Pass the user's id if known (from the session); otherwise it is read from the cookie.
     */
    public static function forget(?int $userId = null): void
    {
        if ($userId === null) {
            $raw = $_COOKIE[self::COOKIE_NAME] ?? '';
            if (is_string($raw) && preg_match('/^([0-9]{1,10})\./', $raw, $m)) {
                $userId = (int) $m[1];
            }
        }
        if ($userId !== null) {
            User::setRememberTokenHash($userId, null);
        }
        self::clearCookie();
    }

    /** Delete only the cookie in this browser (the stored hash stays, other devices are untouched). */
    public static function clearCookie(): void
    {
        self::setCookie('', time() - 42000);
        unset($_COOKIE[self::COOKIE_NAME]);
    }

    private static function setCookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');

        setcookie(self::COOKIE_NAME, $value, [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,   // JavaScript cannot read it
            'samesite' => 'Lax',
        ]);
    }
}
