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
abstract class AdminBase
{
    protected PDO $db;
    private ?array $body = null;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    // ------------------------------------------------------------ who is asking

    /** The logged-in admin (sends 401/403 and stops otherwise). */
    protected function admin(): array
    {
        return \AuthMiddleware::requireAdmin();
    }

    /** Every POST/PATCH/DELETE must carry the CSRF token. */
    protected function requireCsrf(): void
    {
        if (!Csrf::verify($this->input())) {
            $this->fail(403, 'CSRF', 'Your session has changed. Please refresh the page and try again.');
        }
    }

    // ------------------------------------------------------------ reading input

    protected function input(): array
    {
        if ($this->body === null) {
            $type = $_SERVER['CONTENT_TYPE'] ?? '';
            if (str_contains($type, 'application/json')) {
                $data = json_decode((string) file_get_contents('php://input'), true);
                $this->body = is_array($data) ? $data : [];
            } else {
                $this->body = $_POST;
            }
        }
        return $this->body;
    }

    protected function idParam(array $params, string $key = 'id'): int
    {
        $id = $params[$key] ?? '';
        if (!ctype_digit((string) $id) || (int) $id < 1) {
            $this->fail(404, 'NOT_FOUND', 'We could not find that.');
        }
        return (int) $id;
    }

    protected static function str(mixed $v): string
    {
        return is_scalar($v) ? trim((string) $v) : '';
    }

    protected static function bool(mixed $v): bool
    {
        return in_array($v, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    /** [page, perPage, offset] from ?page= and ?per_page= (max 50). */
    protected function paging(int $default = 20): array
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = (int) ($_GET['per_page'] ?? $default);
        $per = min(50, max(1, $per));
        return [$page, $per, ($page - 1) * $per];
    }

    /** Escape % and _ so a search word is matched literally in LIKE. */
    protected static function like(string $s): string
    {
        return '%' . addcslashes(mb_substr($s, 0, 80), '\\%_') . '%';
    }

    // ------------------------------------------------------------ replies

    protected function ok(mixed $data = null, int $status = 200, ?array $meta = null): never
    {
        $body = ['success' => true, 'data' => $data];
        if ($meta !== null) {
            $body['meta'] = $meta;
        }
        $this->send($body, $status);
    }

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
        header('Cache-Control: no-store');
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

    protected function one(string $sql, array $args = []): ?array
    {
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s->fetch() ?: null;
    }

    protected function all(string $sql, array $args = []): array
    {
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s->fetchAll();
    }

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
                 ->execute([$userId, $type, mb_substr($message, 0, 255), $link]);
    }
}
