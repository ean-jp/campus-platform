<?php
declare(strict_types=1);

namespace App\Core;

use PDO;            // PHP Data Objects: PHP's built-in way to talk to MySQL safely
use PDOException;   // the error PDO throws when something goes wrong

/**
 * One shared PDO connection. Usage:
 *   $db   = Database::connection();
 *   $stmt = $db->prepare('SELECT * FROM categories WHERE id = ?');
 *   $stmt->execute([$id]);
 * Always use prepared statements; never put user input into the SQL string.
 */
// Prepared statement = the SQL is sent first with ? placeholders, the values are sent separately,
// so typed input like ' OR 1=1 -- is treated as plain text and can't change the query (no SQL injection).
final class Database
{
    // the single connection, shared by the whole request (null until first used)
    private static ?PDO $pdo = null;

    // Get the database connection, creating it the first time (this pattern is called a "singleton").
    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            // DSN = connection string: which server, port and database, and the character set
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',   // utf8mb4 stores every character, including emoji
                Env::get('DB_HOST', '127.0.0.1'),
                Env::get('DB_PORT', '3306'),
                Env::get('DB_NAME', 'campus_platform')
            );
            try {
                // username and password come from .env, never written in the code
                self::$pdo = new PDO($dsn, Env::get('DB_USER', 'root'), Env::get('DB_PASS', ''), [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // SQL errors throw exceptions instead of failing silently
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // rows come back as ['column' => value] arrays
                    PDO::ATTR_EMULATE_PREPARES   => false,                    // use REAL prepared statements in MySQL (safer)
                ]);
                // NOW() must agree with PHP and Ghana time on hosts in other zones.
                self::$pdo->exec("SET time_zone = '+00:00'");
            } catch (PDOException $e) {
                error_log('DB connection failed: ' . $e->getMessage());   // full detail goes to the server log only
                Response::error('Database unavailable', 500); // generic: never leak details
            }
        }
        return self::$pdo;
    }
}
