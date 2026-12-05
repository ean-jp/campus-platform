<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Campus Resources: services and providers (P2).
 *   GET   /api/v1/admin/services                  POST  /api/v1/admin/services            { name, description? }
 *   PATCH /api/v1/admin/services/{id}             { name?, description?, is_active? }
 *   GET   /api/v1/admin/providers?service_id=     POST  /api/v1/admin/providers           { service_id, name, bio?, login_email? }
 *   PATCH /api/v1/admin/providers/{id}            { name?, bio?, service_id?, is_active?, login_email? }
 *
 * Services and providers are switched off, never deleted (bookings point at them).
 * A service or provider with upcoming confirmed bookings cannot be switched off, because the
 * booking pages only show active ones and those students would lose sight of their booking.
 * login_email links a provider to an existing account, which opens the provider dashboard.
 */
final class ServiceController extends AdminBase
{
    // Reusable SQL piece: how many CONFIRMED bookings are still in the future (date + start time after now)
    private const UPCOMING =
        "SELECT COUNT(*) FROM bookings b
           JOIN time_slots t ON t.id = b.slot_id
           JOIN providers pp ON pp.id = t.provider_id
          WHERE b.status = 'confirmed' AND TIMESTAMP(t.slot_date, t.start_time) > NOW()";

    // ================================================================ services

    // GET /admin/services: every service with its provider count and upcoming bookings.
    public function services(): void
    {
        $this->admin();
        $rows = $this->all(
            "SELECT s.id, s.name, s.description, s.is_active,
                    (SELECT COUNT(*) FROM providers p WHERE p.service_id = s.id AND p.is_active = 1) AS provider_count,
                    (" . self::UPCOMING . " AND pp.service_id = s.id) AS upcoming
               FROM resource_services s ORDER BY s.id"
        );
        $this->ok(array_map([$this, 'shapeService'], $rows));
    }

    // POST /admin/services: add a service (e.g. Writing Centre).
    public function storeService(): void
    {
        $this->admin();
        $this->requireCsrf();
        $in = $this->input();
        $name = $this->validServiceName($in['name'] ?? '', 0);
        $desc = $this->validDescription($in['description'] ?? '');
        $this->db->prepare('INSERT INTO resource_services (name, description, is_active) VALUES (?, ?, 1)')->execute([$name, $desc]);
        $this->ok($this->serviceRow((int) $this->db->lastInsertId()), 201);   // reply with the new row; 201 = Created
    }

    // PATCH /admin/services/{id}: rename, change the description, or switch on/off.
    public function updateService(array $p): void
    {
        $this->admin();
        $this->requireCsrf();
        $id = $this->idParam($p);
        $svc = $this->one('SELECT id, is_active FROM resource_services WHERE id = ?', [$id]);
        if (!$svc) {
            $this->fail(404, 'NOT_FOUND', 'That service was not found.');
        }
        $in = $this->input();
        $set = [];
        $args = [];
        if (array_key_exists('name', $in)) {
            $set[] = 'name = ?';
            $args[] = $this->validServiceName($in['name'], $id);
        }
        if (array_key_exists('description', $in)) {
            $set[] = 'description = ?';
            $args[] = $this->validDescription($in['description']);
        }
        if (array_key_exists('is_active', $in)) {
            $active = self::bool($in['is_active']);
            if (!$active && (int) $svc['is_active'] === 1) {   // switching OFF: refuse if students still have upcoming bookings
                $n = (int) $this->value(self::UPCOMING . ' AND pp.service_id = ?', [$id]);
                if ($n > 0) {
                    $this->fail(409, 'HAS_BOOKINGS', "This service has $n upcoming booking" . ($n === 1 ? '' : 's') . '. Wait until they are done or cancelled before switching it off.');   // 409 = conflict with the current state
                }
            }
            $set[] = 'is_active = ?';
            $args[] = $active ? 1 : 0;
        }
        if (!$set) {
            $this->invalid(['name' => 'Nothing to update.']);
        }
        $args[] = $id;
        $this->db->prepare('UPDATE resource_services SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($args);   // column names are fixed strings from this file; values are ? placeholders
        $this->ok($this->serviceRow($id));
    }

    // ================================================================ providers

    // GET /admin/providers?service_id=: list providers, optionally for one service.
    public function providers(): void
    {
        $this->admin();
        $where = '';
        $args = [];
        $sid = $_GET['service_id'] ?? '';
        if (ctype_digit((string) $sid) && (int) $sid > 0) {   // only a positive whole number is used as a filter
            $where = ' WHERE p.service_id = ?';
            $args[] = (int) $sid;
        }
        $rows = $this->all($this->providerSql() . $where . ' ORDER BY s.name, p.name', $args);
        $this->ok(array_map([$this, 'shapeProvider'], $rows));
    }

    // POST /admin/providers: add a provider. All field errors are collected in $err and sent together.
    public function storeProvider(): void
    {
        $this->admin();
        $this->requireCsrf();
        $in = $this->input();
        $err = [];

        $serviceId = $this->validServiceId($in['service_id'] ?? '', $err);
        $name = $this->validProviderName($in['name'] ?? '', $err);
        $bio = $this->validBio($in['bio'] ?? '', $err);
        $userId = $this->loginUserId($in['login_email'] ?? '', $err);   // optional: link to an existing account so they get the provider dashboard
        if ($err) {
            $this->invalid($err);
        }
        $this->db->prepare('INSERT INTO providers (service_id, user_id, name, bio, is_active) VALUES (?, ?, ?, ?, 1)')
                 ->execute([$serviceId, $userId, $name, $bio === '' ? null : $bio]);
        $this->ok($this->providerRow((int) $this->db->lastInsertId()), 201);
    }

    // PATCH /admin/providers/{id}: change only the fields that were sent.
    public function updateProvider(array $p): void
    {
        $this->admin();
        $this->requireCsrf();
        $id = $this->idParam($p);
        $prov = $this->one('SELECT id, is_active FROM providers WHERE id = ?', [$id]);
        if (!$prov) {
            $this->fail(404, 'NOT_FOUND', 'That provider was not found.');
        }
        $in = $this->input();
        $err = [];
        $set = [];
        $args = [];

        if (array_key_exists('service_id', $in)) {
            $set[] = 'service_id = ?';
            $args[] = $this->validServiceId($in['service_id'], $err);
        }
        if (array_key_exists('name', $in)) {
            $set[] = 'name = ?';
            $args[] = $this->validProviderName($in['name'], $err);
        }
        if (array_key_exists('bio', $in)) {
            $bio = $this->validBio($in['bio'], $err);
            $set[] = 'bio = ?';
            $args[] = $bio === '' ? null : $bio;
        }
        if (array_key_exists('login_email', $in)) {
            $set[] = 'user_id = ?';   // linking an account is what makes that person a provider (see User::isProvider)
            $args[] = $this->loginUserId($in['login_email'], $err);
        }
        if (array_key_exists('is_active', $in)) {
            $active = self::bool($in['is_active']);
            if (!$active && (int) $prov['is_active'] === 1) {
                $n = (int) $this->value(self::UPCOMING . ' AND pp.id = ?', [$id]);
                if ($n > 0) {
                    $this->fail(409, 'HAS_BOOKINGS', "This provider has $n upcoming booking" . ($n === 1 ? '' : 's') . '. Wait until they are done or cancelled before switching them off.');
                }
            }
            $set[] = 'is_active = ?';
            $args[] = $active ? 1 : 0;
        }
        if ($err) {
            $this->invalid($err);
        }
        if (!$set) {
            $this->invalid(['name' => 'Nothing to update.']);
        }
        $args[] = $id;
        $this->db->prepare('UPDATE providers SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($args);
        $this->ok($this->providerRow($id));
    }

    // ================================================================ checks

    // 2-80 characters and not already used by another service.
    private function validServiceName(mixed $raw, int $exceptId): string
    {
        $name = self::str($raw);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $this->invalid(['name' => 'Enter a name (2 to 80 characters).']);
        }
        if ($this->value('SELECT 1 FROM resource_services WHERE name = ? AND id <> ?', [$name, $exceptId])) {
            $this->invalid(['name' => 'A service with this name already exists.']);
        }
        return $name;
    }

    private function validDescription(mixed $raw): string
    {
        $d = self::str($raw);
        if (mb_strlen($d) > 255) {
            $this->invalid(['description' => 'Keep it under 255 characters.']);
        }
        return $d;
    }

    // &$err = passed BY REFERENCE: this function adds its message to the caller's error list.
    private function validServiceId(mixed $raw, array &$err): int
    {
        $s = self::str($raw);
        if (!ctype_digit($s) || !$this->value('SELECT 1 FROM resource_services WHERE id = ? AND is_active = 1', [(int) $s])) {
            $err['service_id'] = 'Choose an active service.';
            return 0;
        }
        return (int) $s;
    }

    private function validProviderName(mixed $raw, array &$err): string
    {
        $name = self::str($raw);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $err['name'] = 'Enter a name (2 to 120 characters).';
        }
        return $name;
    }

    private function validBio(mixed $raw, array &$err): string
    {
        $bio = self::str($raw);
        if (mb_strlen($bio) > 255) {
            $err['bio'] = 'Keep it under 255 characters.';
        }
        return $bio;
    }

    /** '' = no login account. Otherwise the email of an existing, verified, active, non-admin account. */
    private function loginUserId(mixed $raw, array &$err): ?int
    {
        $email = strtolower(self::str($raw));
        if ($email === '') {
            return null;
        }
        $u = $this->one('SELECT id, role, status, email_verified_at FROM users WHERE email = ?', [$email]);   // find the account to link
        if (!$u || $u['status'] !== 'active') {
            $err['login_email'] = 'No active account has this email. The person must sign up first.';
        } elseif ($u['email_verified_at'] === null) {
            $err['login_email'] = 'That account has not verified its email yet.';
        } elseif ($u['role'] === 'admin') {
            $err['login_email'] = 'Admin accounts cannot also be providers.';
        } else {
            return (int) $u['id'];
        }
        return null;
    }

    // ================================================================ shapes

    // Provider + its service name + the linked login email (LEFT JOIN: may have no login) + upcoming bookings
    private function providerSql(): string
    {
        return "SELECT p.id, p.service_id, s.name AS service_name, p.name, p.bio, p.is_active, u.email AS login_email,
                       (" . self::UPCOMING . " AND pp.id = p.id) AS upcoming
                  FROM providers p
                  JOIN resource_services s ON s.id = p.service_id
                  LEFT JOIN users u ON u.id = p.user_id";
    }

    private function serviceRow(int $id): array
    {
        $r = $this->one(
            "SELECT s.id, s.name, s.description, s.is_active,
                    (SELECT COUNT(*) FROM providers p WHERE p.service_id = s.id AND p.is_active = 1) AS provider_count,
                    (" . self::UPCOMING . " AND pp.service_id = s.id) AS upcoming
               FROM resource_services s WHERE s.id = ?", [$id]);
        return $this->shapeService($r);
    }

    private function providerRow(int $id): array
    {
        return $this->shapeProvider($this->one($this->providerSql() . ' WHERE p.id = ?', [$id]));
    }

    private function shapeService(array $r): array
    {
        return ['id' => (int) $r['id'], 'name' => $r['name'], 'description' => $r['description'],
                'is_active' => (bool) $r['is_active'], 'provider_count' => (int) $r['provider_count'],
                'upcoming_bookings' => (int) $r['upcoming']];
    }

    private function shapeProvider(array $r): array
    {
        return ['id' => (int) $r['id'], 'service_id' => (int) $r['service_id'], 'service_name' => $r['service_name'],
                'name' => $r['name'], 'bio' => $r['bio'] ?? '', 'is_active' => (bool) $r['is_active'],
                'login_email' => $r['login_email'] ?? '', 'upcoming_bookings' => (int) $r['upcoming']];
    }
}
