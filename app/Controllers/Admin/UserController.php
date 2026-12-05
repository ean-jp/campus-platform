<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Users (P2).
 *   GET  /api/v1/admin/users?q=&status=active|suspended&type=ashesi|guest&page=
 *   POST /api/v1/admin/users/{id}/status   { "status": "active" | "suspended" }
 *
 * A suspended user is logged out on their very next request, because AuthMiddleware
 * re-reads users.status every time. An admin cannot suspend themselves or another admin.
 */
final class UserController extends AdminBase
{
    // Each user + their shop status (if they have a shop) + whether they are an active provider
    private const SELECT =
        "SELECT u.id, u.full_name, u.email, u.phone, u.account_type, u.role, u.status, u.email_verified_at, u.created_at,
                (SELECT v.status FROM vendors v WHERE v.user_id = u.id LIMIT 1) AS vendor_status,
                EXISTS(SELECT 1 FROM providers p WHERE p.user_id = u.id AND p.is_active = 1) AS is_provider
           FROM users u";

    // GET /admin/users: search + filters + pages.
    public function index(): void
    {
        $this->admin();
        // build the WHERE from fixed pieces of SQL; every user value goes in as a ? placeholder
        $where = [];
        $args = [];

        $q = self::str($_GET['q'] ?? '');
        if ($q !== '') {
            $where[] = "(u.full_name LIKE ? ESCAPE '\\\\' OR u.email LIKE ? ESCAPE '\\\\')";
            $args[] = $args[] = self::like($q);   // the same %search% value twice: once for name, once for email
        }
        if (in_array($_GET['status'] ?? '', ['active', 'suspended'], true)) {   // whitelist: only known values are used
            $where[] = 'u.status = ?';
            $args[] = $_GET['status'];
        }
        if (in_array($_GET['type'] ?? '', ['ashesi', 'guest'], true)) {
            $where[] = 'u.account_type = ?';
            $args[] = $_GET['type'];
        }
        $cond = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        [$page, $per, $offset] = $this->paging(20);   // 20 users per page
        $total = (int) $this->value('SELECT COUNT(*) FROM users u' . $cond, $args);   // total matches, so the page can show 'Page 1 of 3'

        $stmt = $this->db->prepare(self::SELECT . $cond . ' ORDER BY u.created_at DESC, u.id DESC LIMIT ' . $per . ' OFFSET ' . $offset);   // $per and $offset are integers we made, so they are safe in the SQL
        $stmt->execute($args);

        $c = $this->one("SELECT COUNT(*) AS n, SUM(status = 'active') AS active, SUM(status = 'suspended') AS suspended FROM users");
        $this->ok(array_map([$this, 'shape'], $stmt->fetchAll()), 200, [
            'page' => $page, 'per_page' => $per, 'total' => $total, 'total_pages' => (int) ceil($total / $per),
            'counts' => ['all' => (int) $c['n'], 'active' => (int) $c['active'], 'suspended' => (int) $c['suspended']],
        ]);
    }

    // POST /admin/users/{id}/status: suspend or re-activate an account.
    public function setStatus(array $p): void
    {
        $admin = $this->admin();
        $this->requireCsrf();
        $id = $this->idParam($p);
        $to = self::str($this->input()['status'] ?? '');
        if (!in_array($to, ['active', 'suspended'], true)) {
            $this->invalid(['status' => 'Choose active or suspended.']);
        }
        if ($id === (int) $admin['id']) {   // an admin can't lock themselves out
            $this->fail(403, 'SELF', 'You cannot change your own account.');
        }

        $this->db->beginTransaction();
        $u = $this->one('SELECT id, role, status FROM users WHERE id = ? FOR UPDATE', [$id]);   // lock the row during the change
        if (!$u) {
            $this->db->rollBack();
            $this->fail(404, 'NOT_FOUND', 'That user was not found.');
        }
        if ($u['role'] === 'admin') {   // admins are protected from each other
            $this->db->rollBack();
            $this->fail(403, 'ADMIN_ACCOUNT', 'Admin accounts cannot be suspended here.');
        }
        if ($u['status'] === $to) {
            $this->db->rollBack();
            $this->fail(409, 'ALREADY_DONE', "This account is already $to. Refresh to see its latest status.");
        }
        $this->db->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$to, $id]);   // AuthMiddleware checks this column on every request, so a suspended user is out on their next click
        $this->db->commit();

        $this->ok($this->shape($this->one(self::SELECT . ' WHERE u.id = ?', [$id])));
    }

    // Only safe fields leave the server: never password_hash or tokens.
    private function shape(array $r): array
    {
        return [
            'id'            => (int) $r['id'],
            'name'          => $r['full_name'],
            'email'         => $r['email'],
            'phone'         => $r['phone'] ?? '',
            'account_type'  => $r['account_type'],
            'is_admin'      => $r['role'] === 'admin',
            'status'        => $r['status'],
            'verified'      => $r['email_verified_at'] !== null,
            'vendor_status' => $r['vendor_status'],        // null = not a vendor
            'is_provider'   => (bool) $r['is_provider'],
            'joined_at'     => $r['created_at'],
        ];
    }
}
