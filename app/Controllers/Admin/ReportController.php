<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use Throwable;

/**
 * Reported products (P2).
 *   GET  /api/v1/admin/reports?status=open|resolved|all
 *   POST /api/v1/admin/reports/{id}/action   { "action": "dismiss" | "hide" | "remove" | "restore" }
 *
 *   dismiss  open -> dismissed                      (the product is left alone)
 *   hide     open -> item_hidden,  product -> removed   (can be restored later)
 *   remove   open -> item_removed, product -> removed   (final: no restore button)
 *   restore  item_hidden -> dismissed, product -> active again
 *
 * Both hide and remove store items.status = 'removed' (not 'hidden'): 'hidden' is the
 * vendor's own switch and the vendor could turn it back on. ItemController already
 * refuses to edit 'removed' products. Other open reports for the same product are
 * closed together with this one. The report row is locked while it changes.
 */
final class ReportController extends AdminBase
{
    private const SELECT =
        "SELECT r.id, r.status, r.reason, r.created_at, r.resolved_at,
                i.id AS item_id, i.name AS item_name, i.status AS item_status, i.price,
                v.id AS vendor_id, v.shop_name,
                rep.full_name AS reporter_name, res.full_name AS resolver_name,
                (SELECT file_path FROM item_images im WHERE im.item_id = i.id ORDER BY im.sort_order, im.id LIMIT 1) AS image,
                (SELECT COUNT(*) FROM reports o WHERE o.item_id = i.id AND o.status = 'open') AS open_for_item
           FROM reports r
           JOIN items i ON i.id = r.item_id
           JOIN vendors v ON v.id = i.vendor_id
           JOIN users rep ON rep.id = r.reporter_id
           LEFT JOIN users res ON res.id = r.resolved_by";

    public function index(): void
    {
        $this->admin();
        $status = $_GET['status'] ?? 'open';
        $where = match ($status) {
            'resolved' => " WHERE r.status <> 'open'",
            'all'      => '',
            default    => " WHERE r.status = 'open'",
        };
        if (!in_array($status, ['resolved', 'all'], true)) {
            $status = 'open';
        }
        $rows = $this->all(self::SELECT . $where . ' ORDER BY (r.status = \'open\') DESC, r.created_at DESC, r.id DESC LIMIT 200');

        $c = $this->one("SELECT SUM(status = 'open') AS open_n, SUM(status <> 'open') AS resolved_n, COUNT(*) AS n FROM reports");
        $this->ok(array_map([$this, 'shape'], $rows), 200, [
            'status' => $status,
            'counts' => ['open' => (int) $c['open_n'], 'resolved' => (int) $c['resolved_n'], 'all' => (int) $c['n']],
        ]);
    }

    public function act(array $p): void
    {
        $admin = $this->admin();
        $this->requireCsrf();
        $id = $this->idParam($p);
        $action = self::str($this->input()['action'] ?? '');
        if (!in_array($action, ['dismiss', 'hide', 'remove', 'restore'], true)) {
            $this->invalid(['action' => 'Choose dismiss, hide, remove or restore.']);
        }

        $this->db->beginTransaction();
        try {
            $r = $this->one(
                'SELECT r.id, r.item_id, r.status, i.name AS item_name, i.status AS item_status, v.user_id AS owner_id
                   FROM reports r JOIN items i ON i.id = r.item_id JOIN vendors v ON v.id = i.vendor_id
                  WHERE r.id = ? FOR UPDATE', [$id]);
            if (!$r) {
                $this->db->rollBack();
                $this->fail(404, 'NOT_FOUND', 'That report was not found.');
            }
            $itemId = (int) $r['item_id'];

            if ($action === 'restore') {
                if ($r['status'] !== 'item_hidden') {
                    $this->db->rollBack();
                    $this->fail(409, 'BAD_STEP', 'Only a hidden product can be restored. Refresh to see the latest status.');
                }
                if ($r['item_status'] === 'removed') {
                    $this->db->prepare("UPDATE items SET status = 'active' WHERE id = ? AND status = 'removed'")->execute([$itemId]);
                    $this->notify((int) $r['owner_id'], 'item_restored', "Your product {$r['item_name']} is back on sale.", 'vendor/products.html');
                }
                $this->resolve($id, 'dismissed', (int) $admin['id']);
            } else {
                if ($r['status'] !== 'open') {
                    $this->db->rollBack();
                    $this->fail(409, 'ALREADY_DONE', 'This report has already been handled. Refresh to see its latest status.');
                }
                if ($action === 'dismiss') {
                    $this->resolve($id, 'dismissed', (int) $admin['id']);
                } else {
                    if ($r['item_status'] === 'deleted') {
                        $this->db->rollBack();
                        $this->fail(409, 'ITEM_DELETED', 'The vendor already deleted this product. You can dismiss the report.');
                    }
                    $final = $action === 'hide' ? 'item_hidden' : 'item_removed';
                    $this->db->prepare("UPDATE items SET status = 'removed' WHERE id = ? AND status <> 'deleted'")->execute([$itemId]);
                    // close every open report about this product together
                    $this->db->prepare(
                        "UPDATE reports SET status = ?, resolved_by = ?, resolved_at = NOW() WHERE item_id = ? AND status = 'open'"
                    )->execute([$final, $admin['id'], $itemId]);
                    $this->notify((int) $r['owner_id'], 'item_' . ($action === 'hide' ? 'hidden' : 'removed'),
                        "Your product {$r['item_name']} was " . ($action === 'hide' ? 'hidden' : 'removed') . ' by the admin after a report. Contact the admin if you think this is a mistake.',
                        'vendor/products.html');
                }
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        $this->ok($this->shape($this->one(self::SELECT . ' WHERE r.id = ?', [$id])));
    }

    private function resolve(int $reportId, string $status, int $adminId): void
    {
        $this->db->prepare('UPDATE reports SET status = ?, resolved_by = ?, resolved_at = NOW() WHERE id = ?')
                 ->execute([$status, $adminId, $reportId]);
    }

    private function shape(array $r): array
    {
        $open = $r['status'] === 'open';
        return [
            'id'          => (int) $r['id'],
            'status'      => $r['status'],
            'reason'      => $r['reason'],
            'reporter'    => self::shortName($r['reporter_name']),
            'reported_at' => $r['created_at'],
            'resolved_at' => $r['resolved_at'],
            'resolved_by' => $r['resolver_name'],
            'open_for_item' => (int) $r['open_for_item'],
            'item'        => ['id' => (int) $r['item_id'], 'name' => $r['item_name'], 'status' => $r['item_status'],
                              'price' => (float) $r['price'], 'image' => $r['image']],
            'vendor'      => ['id' => (int) $r['vendor_id'], 'shop_name' => $r['shop_name']],
            'actions'     => $open ? ($r['item_status'] === 'deleted' ? ['dismiss'] : ['dismiss', 'hide', 'remove'])
                                   : ($r['status'] === 'item_hidden' ? ['restore'] : []),
        ];
    }
}
