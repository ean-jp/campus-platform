<?php
declare(strict_types=1);

namespace App\Controllers\Vendor;

use App\Services\Csrf;

/**
 * Vendor account (P4).
 *
 *   GET  /api/v1/vendor/me          who is logged in + their shop (or null) + the CSRF token
 *   POST /api/v1/vendor/apply       "Become a vendor" request (status starts as pending)
 *   GET  /api/v1/vendor/stats       numbers for the dashboard
 *   GET  /api/v1/vendor/categories  categories for the product form
 */
final class VendorController extends VendorBase
{
    // GET /vendor/me: every vendor page calls this first to decide what to show
    // (no shop -> apply page, pending -> "waiting", approved -> dashboard).
    public function me(): void
    {
        $user = $this->user();   // must be logged in (401 otherwise)
        $vendor = $this->findVendor((int) $user['id']);

        $unread = $this->db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');   // red number on the bell
        $unread->execute([$user['id']]);

        $waiting = 0;
        if ($vendor && $vendor['status'] === 'approved') {
            $w = $this->db->prepare("SELECT COUNT(*) FROM orders WHERE vendor_id = ? AND status IN ('received','preparing','ready')");   // orders still to finish
            $w->execute([$vendor['id']]);
            $waiting = (int) $w->fetchColumn();
        }

        $name = trim((string) ($user['name'] ?? ''));
        $parts = preg_split('/\s+/', $name) ?: [];
        $initials = mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));

        $this->ok([
            'user' => [
                'name'         => $name,
                'first_name'   => $parts[0] ?? '',
                'initials'     => $initials,
                'account_type' => $user['account_type'] ?? 'guest',
            ],
            'vendor' => $vendor ? [
                'id'          => (int) $vendor['id'],
                'shop_name'   => $vendor['shop_name'],
                'vendor_type' => $vendor['vendor_type'],
                'location'    => $vendor['location'],
                'status'      => $vendor['status'],          // pending | approved | rejected | suspended
                'opens_at'    => $vendor['opens_at'],
                'closes_at'   => $vendor['closes_at'],
                'is_open'     => self::isOpen($vendor['opens_at'], $vendor['closes_at']),
            ] : null,
            'unread_notifications' => (int) $unread->fetchColumn(),
            'waiting_orders'       => $waiting,
            'csrf_token'           => Csrf::token(),   // the page sends this back on every change
        ]);
    }

    /** Handle vendor application form submission and notify admins via bell + email. */
    public function apply(): void
    {
        $user = $this->user();
        $this->requireCsrf();
        if ($this->findVendor((int) $user['id'])) {   // one shop per user
            $this->fail(409, 'ALREADY_APPLIED', 'You already have a vendor request. Check its status on your dashboard.');
        }

        // Normalize incoming shop fields before validating length and Ghana phone format.
        $in = $this->input();
        $err = [];
        $shop = self::str($in['business_name'] ?? '');
        $type = self::str($in['vendor_type'] ?? '');
        $phone = preg_replace('/[\s-]/', '', self::str($in['phone'] ?? ''));   // remove spaces and dashes: '024 000-0000' -> '0240000000'
        $location = self::str($in['location'] ?? '');
        $desc = self::str($in['description'] ?? '');

        if (mb_strlen($shop) < 2 || mb_strlen($shop) > 120) $err['business_name'] = 'Enter a shop name (2 to 120 characters).';
        if (!in_array($type, ['student', 'off_campus'], true)) $err['vendor_type'] = 'Choose student seller or off-campus business.';   // whitelist
        if (!preg_match('/^(\+233|0)\d{9}$/', (string) $phone)) $err['phone'] = 'Enter a Ghana phone number, e.g. 024 000 0000.';   // regex: starts with +233 or 0, then exactly 9 digits
        if (mb_strlen($location) < 2 || mb_strlen($location) > 150) $err['location'] = 'Say where buyers can collect from.';
        if (mb_strlen($desc) < 20 || mb_strlen($desc) > 500) $err['description'] = 'Tell the admin a bit more (20 to 500 characters).';
        if (!self::bool($in['agree'] ?? false)) $err['agree'] = 'Please agree to the marketplace rules.';
        if ($err) {
            $this->invalid($err);
        }

        // Insert the pending vendor row into the approval queue.
        $stmt = $this->db->prepare(
            "INSERT INTO vendors (user_id, shop_name, vendor_type, location, description, phone, status)
             VALUES (?, ?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([$user['id'], $shop, $type, $location, $desc, $phone]);   // status is always 'pending': only an admin can approve
        $vendorId = (int) $this->db->lastInsertId();

        // Let every admin know there is a request to review.
        $admins = $this->db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();   // no user input here, so query() is safe
        foreach ($admins as $a) {
            $this->notify((int) $a['id'], 'vendor_request', "New vendor request: $shop", 'admin/vendors.html');
        }

        // Email the application with 1-click approve button to the app's email
        \App\Services\VendorMailService::sendApplicationReceivedAdmin([
            'id' => $vendorId,
            'shop_name' => $shop,
            'vendor_type' => $type,
            'phone' => $phone,
            'location' => $location,
            'description' => $desc,
        ], $user);

        $this->ok(['id' => $vendorId, 'status' => 'pending'], 201);   // 201 = Created
    }

    /**
     * 1-click Approval endpoint triggered from the admin email.
     * Validates the HMAC token, approves the vendor, and emails them confirmation.
     */
    public function approveViaLink(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $token = (string) ($_GET['token'] ?? '');

        // Reject missing or forged HMAC tokens before touching the database.
        if ($id < 1 || $token === '' || !\App\Services\VendorMailService::verifyApprovalToken($id, $token)) {   // the token is an HMAC signature: it can't be forged without the secret key
            http_response_code(403);
            echo "<!DOCTYPE html><html><body style='font-family:sans-serif;text-align:center;padding:50px;'>
                  <h2 style='color:#ad3537;'>Invalid or expired approval link.</h2>
                  <p>Please log in to review vendor requests.</p></body></html>";
            exit;
        }

        // Look up the vendor record along with the applicant's email and name.
        $stmt = $this->db->prepare(
            "SELECT v.*, u.email, u.full_name FROM vendors v JOIN users u ON u.id = v.user_id WHERE v.id = ?"
        );
        $stmt->execute([$id]);
        $vendor = $stmt->fetch();

        if (!$vendor) {
            http_response_code(404);
            echo "<!DOCTYPE html><html><body style='font-family:sans-serif;text-align:center;padding:50px;'>
                  <h2>Vendor request not found.</h2></body></html>";
            exit;
        }

        // Approve the vendor once and send both in-app notification and email.
        if ($vendor['status'] !== 'approved') {
            $this->db->prepare("UPDATE vendors SET status = 'approved', reviewed_at = NOW() WHERE id = ?")
                     ->execute([$id]);

            $this->notify((int) $vendor['user_id'], 'vendor_approved',
                "Congratulations! Your shop '{$vendor['shop_name']}' has been approved.", 'vendor/index.html');

            // Send confirmation email to the vendor
            \App\Services\VendorMailService::sendVendorApproved(
                (string) $vendor['email'],
                (string) ($vendor['full_name'] ?: 'Vendor'),
                (string) $vendor['shop_name']
            );
        }

        // Render a clean confirmation page for the admin who clicked the email link.

        $shop = htmlspecialchars($vendor['shop_name'], ENT_QUOTES, 'UTF-8');   // escape before putting it in HTML (stops XSS)
        $email = htmlspecialchars($vendor['email'], ENT_QUOTES, 'UTF-8');
        $site = \App\Services\VendorMailService::siteUrl('vendor/index.html');

        header('Content-Type: text/html; charset=UTF-8');
        echo "<!DOCTYPE html>
        <html lang='en'>
        <head>
          <meta charset='utf-8'>
          <title>Vendor Approved · Campus Platform</title>
          <link rel='stylesheet' href='https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&display=swap'>
          <style>
            body { font-family: 'Manrope', sans-serif; background: #f7f6f3; margin: 0; padding: 40px 20px; display: grid; place-items: center; min-height: 80vh; color: #111; }
            .card { background: #fff; border: 1px solid #e7e4de; border-radius: 20px; max-width: 500px; padding: 36px 32px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.06); }
            .badge { display: inline-flex; align-items: center; justify-content: center; width: 64px; height: 64px; border-radius: 50%; background: #ebf8f0; color: #16a34a; font-size: 32px; margin-bottom: 20px; }
            h1 { font-size: 24px; margin: 0 0 10px; font-weight: 800; }
            p { font-size: 15px; color: #666; line-height: 1.5; margin: 0 0 24px; }
            .btn { display: inline-block; background: #AD3537; color: #fff; text-decoration: none; font-weight: 700; font-size: 14.5px; padding: 12px 24px; border-radius: 10px; }
          </style>
        </head>
        <body>
          <div class='card'>
            <div class='badge'>✓</div>
            <h1>Vendor Approved!</h1>
            <p><strong>{$shop}</strong> has been successfully approved. An automated notification email has been dispatched to <strong>{$email}</strong> informing them that they are now eligible to start selling.</p>
            <a class='btn' href='{$site}'>Open Vendor Dashboard</a>
          </div>
        </body>
        </html>";
        exit;
    }

    // GET /vendor/stats: numbers for the dashboard tiles. Every query is limited to THIS vendor's shop.
    public function stats(): void
    {
        $vendor = $this->vendor();   // approved vendors only
        $v = (int) $vendor['id'];

        $q = function (string $sql, array $args = []) {   // small helper: prepare + execute in one step
            $s = $this->db->prepare($sql);
            $s->execute($args);
            return $s;
        };

        // CASE WHEN ... adds up only the matching rows; COALESCE(..., 0) turns "nothing" into 0
        $today = $q(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'completed' AND DATE(updated_at) = CURDATE() THEN total END), 0) AS sales_today,
                COALESCE(SUM(CASE WHEN status = 'completed' AND DATE(updated_at) = CURDATE() - INTERVAL 1 DAY THEN total END), 0) AS sales_yesterday,
                SUM(DATE(created_at) = CURDATE() AND status <> 'cancelled') AS orders_today,
                SUM(status IN ('received','preparing','ready')) AS waiting
               FROM orders WHERE vendor_id = ?", [$v])->fetch();

        $items = $q(
            "SELECT SUM(status IN ('active','hidden')) AS listed, SUM(status = 'active' AND stock = 0) AS sold_out
               FROM items WHERE vendor_id = ?", [$v])->fetch();

        // up to 5 products with 5 or fewer left (low-stock warning)
        $low = $q(
            "SELECT i.id, i.name, i.stock, c.name AS category FROM items i JOIN categories c ON c.id = i.category_id
              WHERE i.vendor_id = ? AND i.status = 'active' AND i.stock <= 5
              ORDER BY i.stock, i.name LIMIT 5", [$v])->fetchAll();

        $rating = $q(
            'SELECT ROUND(AVG(r.rating), 1) AS avg_rating, COUNT(*) AS reviews
               FROM reviews r JOIN items i ON i.id = r.item_id WHERE i.vendor_id = ?', [$v])->fetch();

        $this->ok([
            'today' => [
                'sales'           => (float) $today['sales_today'],
                'sales_yesterday' => (float) $today['sales_yesterday'],
                'orders'          => (int) $today['orders_today'],
                'waiting'         => (int) $today['waiting'],
            ],
            'products' => [
                'listed'   => (int) $items['listed'],
                'sold_out' => (int) $items['sold_out'],
            ],
            'rating' => [
                'average' => $rating['avg_rating'] !== null ? (float) $rating['avg_rating'] : null,
                'reviews' => (int) $rating['reviews'],
            ],
            'low_stock' => array_map(fn($r) => [
                'id' => (int) $r['id'], 'name' => $r['name'], 'stock' => (int) $r['stock'], 'category' => $r['category'],
            ], $low),
        ]);
    }

    // GET /vendor/categories: list for the "Category" dropdown on the product form.
    public function categories(): void
    {
        $this->user();
        $rows = $this->db->query('SELECT id, name, slug FROM categories WHERE is_active = 1 ORDER BY sort_order, name')->fetchAll();
        $this->ok(array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'slug' => $r['slug']], $rows));
    }

    /** Open now? Uses the shop's opening and closing time (null = always open). */
    public static function isOpen(?string $opens, ?string $closes): bool
    {
        if (!$opens || !$closes) {
            return true;
        }
        $now = date('H:i:s');   // current time, e.g. '14:05:00'
        return $opens <= $closes ? ($now >= $opens && $now < $closes) : ($now >= $opens || $now < $closes);   // second case = shop that closes after midnight
    }
}
