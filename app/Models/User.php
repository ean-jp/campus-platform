<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Env;

/**
 * User model (Person 1). Matches the shared schema.sql:
 *   users(full_name, email, phone, password_hash, account_type, role user|admin,
 *         status, email_verified_at, remember_token_hash)
 * "vendor" and "provider" are not stored in users.role. They come from the
 * vendors and providers tables, so we look them up here.
 * All queries use prepared statements.
 */
// Model = the class that talks to one database table. Controllers call these functions
// instead of writing SQL for users themselves.
final class User
{
    /**
     * Account type comes ONLY from the email domain, decided on the server.
     * ashesi.edu.gh (or a subdomain of it) = 'ashesi', anything else = 'guest'.
     * The domain can be changed with ASHESI_DOMAIN in .env.
     */
    public static function accountTypeFor(string $email): string
    {
        $at = strrchr($email, '@');                                          // '@ashesi.edu.gh' (from the LAST @)
        $domain = $at === false ? '' : strtolower(substr($at, 1));           // 'ashesi.edu.gh'
        $ashesi = strtolower((string) Env::get('ASHESI_DOMAIN', 'ashesi.edu.gh'));

        // exact domain, or a subdomain like 'students.ashesi.edu.gh'
        if ($domain === $ashesi || str_ends_with($domain, '.' . $ashesi)) {
            return 'ashesi';
        }
        return 'guest';
    }

    // Find one user by email; null if there is none. (? placeholder = prepared statement, safe from SQL injection)
    public static function findByEmail(string $email): ?array
    {
        $st = Database::connection()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $st->execute([$email]);       // the value is sent separately from the SQL
        return $st->fetch() ?: null;  // fetch() returns false when there is no row; turn that into null
    }

    // Find one user by id; null if there is none.
    public static function findById(int $id): ?array
    {
        $st = Database::connection()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** True if the email is already used by another account (sign-in email or linked email). */
    public static function emailTaken(string $email, int $exceptUserId = 0): bool
    {
        // UNION joins two searches: the main users table AND the extra linked emails table
        $st = Database::connection()->prepare(
            'SELECT 1 FROM users WHERE email = ? AND id <> ?
             UNION
             SELECT 1 FROM user_emails WHERE email = ? AND user_id <> ?
             LIMIT 1'
        );
        $st->execute([$email, $exceptUserId, $email, $exceptUserId]);   // one value per ?, in order
        return $st->fetchColumn() !== false;                              // any row found = taken
    }

    /** New accounts always get the default role ('user') and are unverified. */
    // Note: the password arrives already HASHED (password_hash), the real password is never stored.
    public static function create(string $fullName, string $email, string $passwordHash, string $accountType, ?string $phone): int
    {
        $db = Database::connection();
        $st = $db->prepare(
            'INSERT INTO users (full_name, email, password_hash, account_type, phone)
             VALUES (?, ?, ?, ?, ?)'
        );
        $st->execute([$fullName, $email, $passwordHash, $accountType, $phone]);
        return (int) $db->lastInsertId();   // the AUTO_INCREMENT id MySQL gave the new row
    }

    /** Someone signs up again with an email that was never verified: refresh the pending account. */
    public static function updatePending(int $id, string $fullName, string $passwordHash, string $accountType, ?string $phone): void
    {
        // "AND email_verified_at IS NULL" makes sure a verified account can never be overwritten this way
        $st = Database::connection()->prepare(
            'UPDATE users SET full_name = ?, password_hash = ?, account_type = ?, phone = ?
             WHERE id = ? AND email_verified_at IS NULL'
        );
        $st->execute([$fullName, $passwordHash, $accountType, $phone, $id]);
    }

    // The user typed the right email code: save the time they were verified.
    public static function markVerified(int $id): void
    {
        $st = Database::connection()->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ?');
        $st->execute([$id]);
    }

    // Save a new password HASH (used by "forgot password" and "change password").
    public static function updatePasswordHash(int $id, string $hash): void
    {
        $st = Database::connection()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $st->execute([$hash, $id]);
    }

    /** Save the SHA-256 hash of the "remember me" token (null = forget every remembered device). */
    // Only the hash is stored, so a stolen database can't be used to log in from the cookie value.
    public static function setRememberTokenHash(int $id, ?string $hash): void
    {
        $st = Database::connection()->prepare('UPDATE users SET remember_token_hash = ? WHERE id = ?');
        $st->execute([$hash, $id]);
    }

    // ------------------------------------------------------------ roles

    /** True if this user owns a vendor shop that the admin has approved. */
    // Being a vendor = having a row in the vendors table with status 'approved'.
    public static function isApprovedVendor(int $userId): bool
    {
        $st = Database::connection()->prepare(
            "SELECT 1 FROM vendors WHERE user_id = ? AND status = 'approved' LIMIT 1"
        );
        $st->execute([$userId]);
        return $st->fetchColumn() !== false;   // a row came back = yes
    }

    /** True if this user is the login account of an active resource provider. */
    // Being a provider = the admin linked this account to a row in the providers table.
    public static function isProvider(int $userId): bool
    {
        $st = Database::connection()->prepare(
            'SELECT 1 FROM providers WHERE user_id = ? AND is_active = 1 LIMIT 1'
        );
        $st->execute([$userId]);
        return $st->fetchColumn() !== false;
    }

    /**
     * The one role shown to the front end: admin, vendor, provider or user.
     * users.role gives 'admin'; vendor and provider come from their tables.
     */
    public static function effectiveRole(int $userId, string $storedRole): string
    {
        if ($storedRole === 'admin') {            // 1. admin is stored directly in users.role
            return 'admin';
        }
        if (self::isApprovedVendor($userId)) {    // 2. approved shop in the vendors table
            return 'vendor';
        }
        if (self::isProvider($userId)) {          // 3. linked to an active provider
            return 'provider';
        }
        return 'user';                            // 4. everyone else: normal buyer/student
    }

    /** The array Session::login() expects. Values come from the database only. */
    // Never build this from what the browser sent: a user could claim to be 'admin'.
    public static function toSession(array $row): array
    {
        $id = (int) $row['id'];
        return [
            'id'           => $id,
            'name'         => $row['full_name'],
            'email'        => $row['email'],
            'role'         => self::effectiveRole($id, (string) $row['role']),
            'account_type' => $row['account_type'],
        ];
    }
}
