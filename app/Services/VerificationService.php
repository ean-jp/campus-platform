<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * 6-digit email codes. Rules from the plan:
 *  - the code is stored HASHED (never in plain text)
 *  - it expires after 10 minutes
 *  - 5 wrong tries max, then the code is dead and a new one must be requested
 *  - a new code cancels the old ones; a new code can be requested once per minute
 *
 * Time is always measured by MySQL (NOW()) so PHP and MySQL clocks cannot disagree.
 */
final class VerificationService
{
    public const TTL_MINUTES    = 10;   // a code lives 10 minutes
    public const MAX_ATTEMPTS   = 5;   // 5 wrong guesses, then the code is dead
    public const RESEND_SECONDS = 60;   // at most one new code per minute

    /** Seconds the user still has to wait before a new code may be sent (0 = go ahead). */
    public static function secondsUntilResend(int $userId, string $purpose): int
    {
        $st = Database::connection()->prepare(
            // age in seconds of the newest code (MySQL does the time maths with NOW())
            'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM verification_codes
             WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1'
        );
        $st->execute([$userId, $purpose]);
        // false = no code was ever sent, so the user may ask straight away
        $age = $st->fetchColumn();
        if ($age === false) {
            return 0;
        }
        return max(0, self::RESEND_SECONDS - (int) $age);   // e.g. sent 20 s ago -> wait 40 s more
    }

    /**
     * Throw away the code that is still waiting to be used. Called when the email
     * could not be sent, so the user can try again straight away instead of
     * waiting out the one-code-per-minute limit for a code they never received.
     */
    public static function discardUnused(int $userId, string $purpose): void
    {
        $st = Database::connection()->prepare(
            'DELETE FROM verification_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL'
        );
        $st->execute([$userId, $purpose]);
    }

    /** Create a new code and return it in plain text (to be emailed, never stored). */
    public static function issue(int $userId, string $email, string $purpose): string
    {
        // random_int is cryptographically secure; str_pad keeps leading zeros, e.g. 42 -> '000042'
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $db = Database::connection();

        // Transaction: the two steps below happen together or not at all
        $db->beginTransaction();
        try {
            $st = $db->prepare(
                // step 1: cancel any older unused code for this purpose
                'UPDATE verification_codes SET used_at = NOW()
                 WHERE user_id = ? AND purpose = ? AND used_at IS NULL'
            );
            $st->execute([$userId, $purpose]);

            $st = $db->prepare(
                // step 2: save the new code HASHED (password_hash), expiring in 10 minutes
                'INSERT INTO verification_codes (user_id, email, code_hash, purpose, expires_at)
                 VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . self::TTL_MINUTES . ' MINUTE))'
            );
            $st->execute([$userId, $email, password_hash($code, PASSWORD_DEFAULT), $purpose]);
            $db->commit();   // save both steps
        } catch (\Throwable $e) {
            $db->rollBack();   // something failed: undo both steps
            throw $e;
        }
        return $code;   // plain code goes ONLY into the email, never into the database
    }

    /**
     * Check a code.
     * Returns ['status' => 'ok'|'invalid'|'expired'|'locked', 'remaining' => tries left].
     * The try counter goes up BEFORE the check and is saved even when the code is wrong.
     */
    public static function verify(int $userId, string $email, string $purpose, string $code): array
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $st = $db->prepare(
                // newest unused code for this user + email + purpose.
                // FOR UPDATE locks the row, so two guesses sent at the same time can't both slip past the 5-try limit
                'SELECT id, code_hash, attempts, (expires_at < NOW()) AS is_expired
                 FROM verification_codes
                 WHERE user_id = ? AND email = ? AND purpose = ? AND used_at IS NULL
                 ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $st->execute([$userId, $email, $purpose]);
            $row = $st->fetch();

            // no code, or older than 10 minutes
            if (!$row || (int) $row['is_expired'] === 1) {
                $db->commit();
                return ['status' => 'expired', 'remaining' => 0];
            }
            // already 5 wrong tries: the code is locked
            if ((int) $row['attempts'] >= self::MAX_ATTEMPTS) {
                $db->commit();
                return ['status' => 'locked', 'remaining' => 0];
            }

            // count this try FIRST and save it, even if the code turns out wrong
            $attempts = (int) $row['attempts'] + 1;
            $db->prepare('UPDATE verification_codes SET attempts = ? WHERE id = ?')
               ->execute([$attempts, $row['id']]);

            // password_verify compares the typed code with the stored hash
            if (!password_verify($code, $row['code_hash'])) {
                $db->commit();
                return ['status' => 'invalid', 'remaining' => self::MAX_ATTEMPTS - $attempts];
            }

            // correct: mark the code used so it can never be used twice
            $db->prepare('UPDATE verification_codes SET used_at = NOW() WHERE id = ?')
               ->execute([$row['id']]);
            $db->commit();
            return ['status' => 'ok', 'remaining' => self::MAX_ATTEMPTS - $attempts];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
