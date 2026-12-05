<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Failed-login tracking. 5 wrong passwords for one email in 15 minutes
 * (or 20 from one IP) locks further attempts until the window passes.
 */
// Why: this stops "brute force" attacks, where a program tries thousands of passwords.
final class LoginAttempt
{
    public const MAX_FAILURES_PER_EMAIL = 5;    // wrong passwords allowed for ONE account
    public const MAX_FAILURES_PER_IP    = 20;   // wrong passwords allowed from ONE computer (IP), across all accounts
    public const WINDOW_MINUTES         = 15;   // only failures in the last 15 minutes count

    // True when this email or this IP has failed too many times recently.
    public static function isLocked(string $email, string $ip): bool
    {
        $db = Database::connection();

        // Count failed logins for this email in the last 15 minutes
        // (WINDOW_MINUTES is our own constant, not user input, so it is safe to put in the SQL)
        $st = $db->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE email = ? AND success = 0
               AND attempted_at > (NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)'
        );
        $st->execute([$email]);
        if ((int) $st->fetchColumn() >= self::MAX_FAILURES_PER_EMAIL) {   // 5 or more = locked
            return true;
        }

        // Same count, but for this IP address (stops one attacker trying many different emails)
        $st = $db->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = ? AND success = 0
               AND attempted_at > (NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)'
        );
        $st->execute([$ip]);
        return (int) $st->fetchColumn() >= self::MAX_FAILURES_PER_IP;
    }

    // Save one login try (success 1 or failure 0) with the time it happened.
    public static function record(string $email, string $ip, bool $success): void
    {
        $st = Database::connection()->prepare(
            'INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, ?)'
        );
        $st->execute([$email, $ip, $success ? 1 : 0]);   // true/false stored as 1/0
    }

    /** After a successful login the failure counter starts again. */
    public static function clearFailures(string $email): void
    {
        $st = Database::connection()->prepare('DELETE FROM login_attempts WHERE email = ? AND success = 0');
        $st->execute([$email]);
    }
}
