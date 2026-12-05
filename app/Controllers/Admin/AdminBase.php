<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Csrf;
use App\Core\Database;
use PDO;

require_once dirname(__DIR__, 2) . '/Core/Session.php';
require_once dirname(__DIR__, 2) . '/Middleware/AuthMiddleware.php';

/**
 * Shared helpers for every admin controller (P2).
 *
 * Every admin endpoint starts with $this->admin(). It re-reads the user from the
 * database on each request, so a demoted or suspended admin loses access at once.
 * Hiding a button in the page is never the protection; this check is.
 *
 * Replies use the shapes in docs/API-GUIDE.md section 5:
 *   { success:true, data, meta? }  or  { success:false, error:{ code, message, fields? } }
 */
// abstract = never used on its own; each admin controller "extends AdminBase" to reuse these helpers (inheritance)
abstract class AdminBase
{
    protected PDO $db;   // database connection, shared by the child controllers
    private ?array $body = null;   // request body, read once

    // Runs automatically when the Router creates the controller object.
    public function __construct()
    {
        $this->db = Database::connection();
    }

    // ------------------------------------------------------------ who is asking

    /** The logged-in admin (sends 401/403 and stops otherwise). */
    protected function admin(): array
    {
        return \AuthMiddleware::requireAdmin();   // 401 if not logged in, 403 if not an admin; checked on the server every time
    }

    /** Every POST/PATCH/DELETE must carry the CSRF token. */
    protected function requireCsrf(): void
    {
        if (!Csrf::verify($this->input())) {   // token missing or wrong = request may come from another website
            $this->fail(403, 'CSRF', 'Your session has changed. Please refresh the page and try again.');
        }
    }

    // ------------------------------------------------------------ reading input

    // Read the request body: JSON (from fetch) or a normal form post.
    protected function input(): array
    {
        if ($this->body === null) {
            $type = $_SERVER['CONTENT_TYPE'] ?? '';
            if (str_contains($type, 'application/json')) {   // the browser said the body is JSON
                $data = json_decode((string) file_get_contents('php://input'), true);
                $this->body = is_array($data) ? $data : [];
            } else {
                $this->body = $_POST;
            }
        }
        return $this->body;
    }

    // Get {id} from the URL and make sure it is a positive whole number (stops ids like "1 OR 1=1").
    protected function idParam(array $params, string $key = 'id'): int
    {
        $id = $params[$key] ?? '';
        if (!ctype_digit((string) $id) || (int) $id < 1) {   // ctype_digit = only the characters 0-9
            $this->fail(404, 'NOT_FOUND', 'We could not find that.');
        }
        return (int) $id;
    }

    // Any value -> trimmed text; arrays/objects become an empty string.
    protected static function str(mixed $v): string
    {
        return is_scalar($v) ? trim((string) $v) : '';
    }

    // Checkbox-style values -> true/false.
    protected static function bool(mixed $v): bool
    {
        return in_array($v, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    /** [page, perPage, offset] from ?page= and ?per_page= (max 50). */
    protected function paging(int $default = 20): array
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = (int) ($_GET['per_page'] ?? $default);
        $per = min(50, max(1, $per));   // keep per_page between 1 and 50 so nobody can ask for a million rows
        return [$page, $per, ($page - 1) * $per];
    }

    /** Escape % and _ so a search word is matched literally in LIKE. */
    protected static function like(string $s): string
    {
        return '%' . addcslashes(mb_substr($s, 0, 80), '\\%_') . '%';   // %word% = 'contains word'; escaping stops the user's own % or _ acting as wildcards
    }

    // ------------------------------------------------------------ replies

    // Success reply. "never" return type = this function always stops the script (exit).
    protected function ok(mixed $data = null, int $status = 200, ?array $meta = null): never
    {
        $body = ['success' => true, 'data' => $data];
        if ($meta !== null) {
            $body['meta'] = $meta;
        }
        $this->send($body, $status);
    }

    // Error reply with an HTTP status and a short code the JS can check, e.g. 404 NOT_FOUND.
    protected function fail(int $status, string $code, string $message, array $fields = []): never
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields) {
            $error['fields'] = $fields;
        }
        $this->send(['success' => false, 'error' => $error], $status);
    }

    /** 422 with one message per bad field, shown under the inputs by UI.fieldErrors(). */
    protected function invalid(array $fields): never
    {
        $this->fail(422, 'VALIDATION', 'Please check the highlighted fields.', $fields);
    }

    private function send(array $body, int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');   // admin data must not be saved in the browser cache
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // ------------------------------------------------------------ small helpers

    /** "Kofi Owusu" -> "Kofi O." */
    protected static function shortName(string $full): string
    {
        $parts = preg_split('/\s+/', trim($full)) ?: [];
        if (count($parts) < 2) {
            return $parts[0] ?? 'User';
        }
        return $parts[0] . ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.';
    }

    // Run a prepared query and return ONE row (or null).
    protected function one(string $sql, array $args = []): ?array
    {
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s->fetch() ?: null;
    }

    // Run a prepared query and return ALL rows.
    protected function all(string $sql, array $args = []): array
    {
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s->fetchAll();
    }

    // Run a prepared query and return the first column of the first row (e.g. a COUNT).
    protected function value(string $sql, array $args = []): mixed
    {
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s->fetchColumn();
    }

    /** Add a row to the notifications table (shown in the bell). */
    protected function notify(int $userId, string $type, string $message, ?string $link = null): void
    {
        $this->db->prepare('INSERT INTO notifications (user_id, type, message, link) VALUES (?, ?, ?, ?)')
                 ->execute([$userId, $type, mb_substr($message, 0, 255), $link]);   // message cut to 255 characters to fit the column
    }
}
