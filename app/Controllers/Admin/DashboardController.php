<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Csrf;
use DateTimeImmutable;

/**
 * Admin home (P2).
 *   GET /api/v1/admin/me      who is logged in + CSRF token + numbers for the menu badges
 *   GET /api/v1/admin/stats   counts for the home tiles, plus the two charts
 */
final class DashboardController extends AdminBase
{
    // GET /admin/me: the admin page calls this first. Not an admin -> 403 and the page shows "Admin access only".
    public function me(): void
    {
        $user = $this->admin();   // server-side admin check
        $name = trim((string) ($user['name'] ?? ''));
        $parts = preg_split('/\s+/', $name) ?: [];
        $initials = mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));   // e.g. 'Test Admin' -> 'TA' for the round badge

        $this->ok([
            'user' => ['name' => $name, 'first_name' => $parts[0] ?? '', 'initials' => $initials],
            'pending_vendors' => (int) $this->value("SELECT COUNT(*) FROM vendors WHERE status = 'pending'"),   // red number next to Vendors in the menu
            'open_reports'    => (int) $this->value("SELECT COUNT(*) FROM reports WHERE status = 'open'"),
            'csrf_token'      => Csrf::token(),   // the page puts this in a <meta> tag and sends it on every change
        ]);
    }

    // GET /admin/stats: numbers for the home tiles and the two charts.
    public function stats(): void
    {
        $this->admin();

        $users = $this->one("SELECT COUNT(*) AS total, SUM(status = 'suspended') AS suspended FROM users");   // SUM(condition) counts the rows where it is true (true = 1, false = 0)
        $vendors = $this->one("SELECT COUNT(*) AS total, SUM(status = 'approved') AS approved, SUM(status = 'pending') AS pending FROM vendors");
        $orders = $this->one("SELECT COUNT(*) AS total, SUM(DATE(created_at) = CURDATE()) AS today, SUM(status IN ('received','preparing','ready')) AS active FROM orders");
        $bookings = $this->one(   // upcoming = confirmed and the slot's date+time is still in the future
            "SELECT COUNT(*) AS total,
                    SUM(b.status = 'confirmed' AND TIMESTAMP(t.slot_date, t.start_time) > NOW()) AS upcoming
               FROM bookings b JOIN time_slots t ON t.id = b.slot_id"
        );

        // Orders per day for the last 14 days (cancelled orders are not counted). Days with no orders show 0.
        $today = new DateTimeImmutable((string) $this->value('SELECT CURDATE()'));
        $rows = $this->all(
            "SELECT DATE(created_at) AS day, COUNT(*) AS n FROM orders
              WHERE status <> 'cancelled' AND created_at >= CURDATE() - INTERVAL 13 DAY
              GROUP BY DATE(created_at)"
        );
        $byDay = array_column($rows, 'n', 'day');   // ['2026-12-01' => 3, ...] so we can look up each day
        $series = [];
        // fill all 14 days, using 0 for days with no orders (so the chart has no gaps)
        for ($i = 13; $i >= 0; $i--) {
            $d = $today->modify("-$i day")->format('Y-m-d');
            $series[] = ['date' => $d, 'total' => (int) ($byDay[$d] ?? 0)];
        }

        // Bookings per service (cancelled bookings are not counted).
        // LEFT JOIN keeps services that have no bookings yet (they show 0)
        $perService = $this->all(
            "SELECT s.name, COUNT(b.id) AS total
               FROM resource_services s
               LEFT JOIN providers p  ON p.service_id = s.id
               LEFT JOIN time_slots t ON t.provider_id = p.id
               LEFT JOIN bookings b   ON b.slot_id = t.id AND b.status <> 'cancelled'
              WHERE s.is_active = 1
              GROUP BY s.id, s.name ORDER BY s.name"
        );

        $this->ok([
            'counts' => [
                'users'            => (int) $users['total'],
                'users_suspended'  => (int) $users['suspended'],
                'vendors'          => (int) $vendors['total'],
                'vendors_approved' => (int) $vendors['approved'],
                'vendors_pending'  => (int) $vendors['pending'],
                'orders'           => (int) $orders['total'],
                'orders_today'     => (int) $orders['today'],
                'orders_active'    => (int) $orders['active'],
                'bookings'         => (int) $bookings['total'],
                'bookings_upcoming' => (int) $bookings['upcoming'],
                'open_reports'     => (int) $this->value("SELECT COUNT(*) FROM reports WHERE status = 'open'"),
            ],
            'orders_per_day'       => $series,
            'bookings_per_service' => array_map(fn($r) => ['name' => $r['name'], 'total' => (int) $r['total']], $perService),
        ]);
    }
}
