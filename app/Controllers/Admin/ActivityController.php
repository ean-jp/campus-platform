<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Orders and bookings overview (P2). Read-only.
 *   GET /api/v1/admin/orders?status=received|preparing|ready|completed|cancelled|all&page=
 *   GET /api/v1/admin/bookings?status=confirmed|cancelled|completed|no_show|all&page=
 *
 * PRIVACY: bookings.provider_notes holds private counselling notes. The admin must never
 * read them, so that column is never selected anywhere in this file. Keep it that way.
 * Buyers and students are shown by short name only ("Kofi O.").
 */
final class ActivityController extends AdminBase
{
    private const ORDER_STATUS = ['received', 'preparing', 'ready', 'completed', 'cancelled'];   // the only statuses allowed in the filter
    private const BOOKING_STATUS = ['confirmed', 'cancelled', 'completed', 'no_show'];

    // GET /admin/orders: every order on the marketplace, newest first, 15 per page.
    public function orders(): void
    {
        $this->admin();
        $status = $_GET['status'] ?? 'all';
        $where = '';
        $args = [];
        if (in_array($status, self::ORDER_STATUS, true)) {   // whitelist check before using it
            $where = ' WHERE o.status = ?';
            $args[] = $status;
        } else {
            $status = 'all';
        }
        [$page, $per, $offset] = $this->paging(15);
        $total = (int) $this->value('SELECT COUNT(*) FROM orders o' . $where, $args);

        // order + shop (JOIN vendors) + buyer (JOIN users) + how many items + the first item name
        $stmt = $this->db->prepare(
            "SELECT o.id, o.status, o.total, o.fulfilment, o.created_at,
                    v.shop_name, u.full_name, u.account_type,
                    (SELECT COALESCE(SUM(quantity), 0) FROM order_items WHERE order_id = o.id) AS item_count,
                    (SELECT item_name FROM order_items WHERE order_id = o.id ORDER BY id LIMIT 1) AS first_item
               FROM orders o
               JOIN vendors v ON v.id = o.vendor_id
               JOIN users u ON u.id = o.user_id" . $where .
            ' ORDER BY o.created_at DESC, o.id DESC LIMIT ' . $per . ' OFFSET ' . $offset
        );
        $stmt->execute($args);

        $counts = array_fill_keys(self::ORDER_STATUS, 0);   // start every tab at 0
        foreach ($this->all('SELECT status, COUNT(*) AS n FROM orders GROUP BY status') as $c) {
            $counts[$c['status']] = (int) $c['n'];
        }
        $counts['all'] = array_sum($counts);

        $rows = array_map(fn($r) => [
            'id' => (int) $r['id'], 'status' => $r['status'], 'total' => (float) $r['total'], 'fulfilment' => $r['fulfilment'],
            'placed_at' => $r['created_at'], 'vendor' => $r['shop_name'],
            'buyer' => self::shortName($r['full_name']), 'buyer_type' => $r['account_type'],   // privacy: 'Kofi O.'
            'item_count' => (int) $r['item_count'], 'summary' => $r['first_item'],
        ], $stmt->fetchAll());

        $this->ok($rows, 200, ['page' => $page, 'per_page' => $per, 'total' => $total,
                               'total_pages' => (int) ceil($total / $per), 'status' => $status, 'counts' => $counts]);
    }

    // GET /admin/bookings: every campus-resource booking, read-only.
    public function bookings(): void
    {
        $this->admin();
        $status = $_GET['status'] ?? 'all';
        $where = '';
        $args = [];
        if (in_array($status, self::BOOKING_STATUS, true)) {
            $where = ' WHERE b.status = ?';
            $args[] = $status;
        } else {
            $status = 'all';
        }
        [$page, $per, $offset] = $this->paging(15);
        $total = (int) $this->value('SELECT COUNT(*) FROM bookings b' . $where, $args);

        // NOTE: provider_notes is deliberately NOT in this column list.
        $stmt = $this->db->prepare(
            "SELECT b.id, b.status, b.created_at,
                    t.slot_date, t.start_time, t.end_time,
                    p.name AS provider, s.name AS service, u.full_name
               FROM bookings b
               JOIN time_slots t ON t.id = b.slot_id
               JOIN providers p ON p.id = t.provider_id
               JOIN resource_services s ON s.id = p.service_id
               JOIN users u ON u.id = b.user_id" . $where .
            ' ORDER BY t.slot_date DESC, t.start_time DESC, b.id DESC LIMIT ' . $per . ' OFFSET ' . $offset
        );
        $stmt->execute($args);

        $counts = array_fill_keys(self::BOOKING_STATUS, 0);
        foreach ($this->all('SELECT status, COUNT(*) AS n FROM bookings GROUP BY status') as $c) {
            $counts[$c['status']] = (int) $c['n'];
        }
        $counts['all'] = array_sum($counts);

        $rows = array_map(fn($r) => [
            'id' => (int) $r['id'], 'status' => $r['status'], 'service' => $r['service'], 'provider' => $r['provider'],
            'student' => self::shortName($r['full_name']),   // privacy: short name only
            'date' => $r['slot_date'], 'start' => substr($r['start_time'], 0, 5), 'end' => substr($r['end_time'], 0, 5),
            'booked_at' => $r['created_at'],
        ], $stmt->fetchAll());

        $this->ok($rows, 200, ['page' => $page, 'per_page' => $per, 'total' => $total,
                               'total_pages' => (int) ceil($total / $per), 'status' => $status, 'counts' => $counts]);
    }
}
