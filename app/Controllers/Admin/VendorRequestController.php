<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use Throwable;

/**
 * Vendor requests (P2).
 *   GET  /api/v1/admin/vendors?status=pending|approved|rejected|suspended|all
 *   POST /api/v1/admin/vendors/{id}/status   { "status": "approved" | "rejected" | "suspended" }
 *
 * Allowed moves:  pending -> approved | rejected,  approved -> suspended,
 *                 suspended -> approved (reinstate),  rejected -> approved (reconsider).
 * The vendor row is locked while it changes, so two admins clicking at once cannot clash.
 * The owner gets a notification for every change. Buyers only ever see approved shops
 * (CatalogController checks vendors.status), so suspending a shop hides it at once.
 */
final class VendorRequestController extends AdminBase
{
    private const NEXT = [
        'pending'   => ['approved', 'rejected'],
        'approved'  => ['suspended'],
        'suspended' => ['approved'],
        'rejected'  => ['approved'],
    ];

    private const SELECT =
        "SELECT v.id, v.shop_name, v.vendor_type, v.location, v.description, v.phone, v.status, v.created_at, v.reviewed_at,
                u.full_name AS owner_name, u.email AS owner_email, u.account_type AS owner_type,
                r.full_name AS reviewer_name,
                (SELECT COUNT(*) FROM items i WHERE i.vendor_id = v.id AND i.status <> 'deleted') AS item_count
           FROM vendors v
           JOIN users u ON u.id = v.user_id
           LEFT JOIN users r ON r.id = v.reviewed_by";

    public function index(): void
    {
        $this->admin();
        $status = $_GET['status'] ?? 'pending';
        $where = '';
        $args = [];
        if (isset(self::NEXT[$status])) {
            $where = ' WHERE v.status = ?';
            $args[] = $status;
        } else {
            $status = 'all';
        }
        $rows = $this->all(self::SELECT . $where . " ORDER BY (v.status = 'pending') DESC, v.created_at DESC, v.id DESC LIMIT 200", $args);

        $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'suspended' => 0];
        foreach ($this->all('SELECT status, COUNT(*) AS n FROM vendors GROUP BY status') as $c) {
            $counts[$c['status']] = (int) $c['n'];
        }
        $counts['all'] = array_sum($counts);

        $this->ok(array_map([$this, 'shape'], $rows), 200, ['counts' => $counts, 'status' => $status]);
    }

    public function setStatus(array $p): void
    {
        $admin = $this->admin();
        $this->requireCsrf();
        $id = $this->idParam($p);
        $to = self::str($this->input()['status'] ?? '');
        if (!in_array($to, ['approved', 'rejected', 'suspended'], true)) {
            $this->invalid(['status' => 'Choose approved, rejected or suspended.']);
        }

        $this->db->beginTransaction();
        try {
            $v = $this->one('SELECT id, user_id, shop_name, status FROM vendors WHERE id = ? FOR UPDATE', [$id]);
            if (!$v) {
                $this->db->rollBack();
                $this->fail(404, 'NOT_FOUND', 'That vendor was not found.');
            }
            if ($v['status'] === $to) {
                $this->db->rollBack();
                $this->fail(409, 'ALREADY_DONE', "This shop is already $to. Refresh to see its latest status.");
            }
            if (!in_array($to, self::NEXT[$v['status']] ?? [], true)) {
                $this->db->rollBack();
                $this->fail(409, 'BAD_STEP', "A shop that is \"{$v['status']}\" cannot be moved to \"$to\". Refresh to see its latest status.");
            }

            $this->db->prepare('UPDATE vendors SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?')
                     ->execute([$to, $admin['id'], $id]);

            $name = $v['shop_name'];
            [$type, $msg, $link] = match ($to) {
                'approved'  => ['vendor_approved', "Your shop $name was approved. You can now add products and take orders.", 'vendor/index.html'],
                'rejected'  => ['vendor_rejected', "Your vendor request for $name was not approved. Contact the admin if you think this is a mistake.", null],
                'suspended' => ['vendor_suspended', "Your shop $name has been suspended. Please contact the admin.", null],
            };
            $this->notify((int) $v['user_id'], $type, $msg, $link);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;   // the router logs it and answers "Something went wrong"
        }

        $row = $this->one(self::SELECT . ' WHERE v.id = ?', [$id]);
        if ($to === 'approved' && $row && !empty($row['owner_email'])) {
            \App\Services\VendorMailService::sendVendorApproved(
                (string) $row['owner_email'],
                (string) ($row['owner_name'] ?: 'Vendor'),
                (string) $row['shop_name']
            );
        }
        $this->ok($this->shape($row));
    }

    private function shape(array $r): array
    {
        return [
            'id'            => (int) $r['id'],
            'shop_name'     => $r['shop_name'],
            'vendor_type'   => $r['vendor_type'],
            'location'      => $r['location'] ?? '',
            'description'   => $r['description'] ?? '',
            'phone'         => $r['phone'] ?? '',
            'status'        => $r['status'],
            'next_steps'    => self::NEXT[$r['status']] ?? [],
            'owner'         => ['name' => $r['owner_name'], 'email' => $r['owner_email'], 'account_type' => $r['owner_type']],
            'item_count'    => (int) $r['item_count'],
            'requested_at'  => $r['created_at'],
            'reviewed_at'   => $r['reviewed_at'],
            'reviewed_by'   => $r['reviewer_name'],
        ];
    }
}
