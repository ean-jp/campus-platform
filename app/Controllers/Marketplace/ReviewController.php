<?php
declare(strict_types=1);

namespace App\Controllers\Marketplace;

use App\Core\Database;
use App\Core\Response;
use App\Services\Shop\CurrentUser;
use App\Services\Shop\Input;

/**
 * POST /api/v1/reviews   { item_id, rating (1-5), comment? }
 * Buyers can review an item once after they have a completed order containing it.
 */
final class ReviewController
{
    /** Validate and store a buyer's item review, then notify and email the vendor. */
    public static function create(): void
    {
        // Require an authenticated user and validate item_id and rating (1-5).
        $user   = CurrentUser::require();
        $body   = Input::body();
        $itemId = Input::int($body, 'item_id');
        $rating = Input::int($body, 'rating', null, 1, 5);   // only 1 to 5 stars accepted
        $comment = Input::text($body, 'comment', null, 500);

        if ($itemId === null) {
            Response::error("'item_id' is required", 422);
        }
        if ($rating === null) {
            Response::error("'rating' must be a whole number between 1 and 5", 422);
        }

        // Fetch the item and its vendor owner details; block self-reviews.
        $db = Database::connection();
        $s = $db->prepare(
            "SELECT i.id, i.name AS item_name, v.shop_name, v.user_id AS owner, u.email AS owner_email, u.full_name AS owner_name
             FROM items i
             JOIN vendors v ON v.id = i.vendor_id
             JOIN users u ON u.id = v.user_id
             WHERE i.id = ? AND i.status = 'active' AND v.status = 'approved'"   // only products on sale from approved shops
        );
        $s->execute([$itemId]);
        $item = $s->fetch();
        if (!$item) {
            Response::error('Item not found', 404);
        }
        if ((int)$item['owner'] === (int)$user['id']) {
            Response::error('You cannot review your own listing', 422);
        }

        // Verify the buyer actually completed an order containing this item.
        $bought = $db->prepare(
            "SELECT 1
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
             WHERE o.user_id = ? AND o.status = 'completed' AND oi.item_id = ?
             LIMIT 1"
        );
        $bought->execute([$user['id'], $itemId]);   // did THIS user complete an order with THIS product?
        if (!$bought->fetchColumn()) {
            Response::error('You can only review items from a completed order', 422);
        }

        // Prevent duplicate reviews from the same buyer on the same item.
        $dup = $db->prepare('SELECT 1 FROM reviews WHERE item_id = ? AND user_id = ?');   // one review per person per product
        $dup->execute([$itemId, $user['id']]);
        if ($dup->fetchColumn()) {
            Response::error('You have already reviewed this item', 409);
        }

        // Persist the review and trigger email + in-app notification to the vendor.
        $db->prepare('INSERT INTO reviews (item_id, user_id, rating, comment) VALUES (?, ?, ?, ?)')
           ->execute([$itemId, $user['id'], $rating, $comment]);
        $reviewId = (int)$db->lastInsertId();

        if ($item && !empty($item['owner_email'])) {
            $reviewerName = (string) ($user['name'] ?? $user['full_name'] ?? 'A customer');
            \App\Services\VendorMailService::sendNewReviewToVendor(
                (string) $item['owner_email'],
                (string) ($item['owner_name'] ?: 'Vendor'),
                (string) $item['shop_name'],
                (string) $item['item_name'],
                $rating,
                $comment,
                $reviewerName
            );

            $db->prepare('INSERT INTO notifications (user_id, type, message, link) VALUES (?, ?, ?, ?)')
               ->execute([
                   $item['owner'],
                   'new_review',
                   sprintf('New %d★ rating on %s from %s', $rating, $item['item_name'], $reviewerName),
                   'index.html'
               ]);
        }

        // Recompute the item's updated average rating and total review count.
        $agg = $db->prepare('SELECT ROUND(AVG(rating), 1) AS avg, COUNT(*) AS n FROM reviews WHERE item_id = ?');   // AVG and COUNT are SQL aggregate functions: e.g. 4.3 stars from 12 reviews
        $agg->execute([$itemId]);
        $a = $agg->fetch();

        Response::success([
            'id'     => $reviewId,
            'rating' => [
                'avg'   => $a['avg'] !== null ? (float)$a['avg'] : null,
                'count' => (int)$a['n'],
            ],
            'message' => 'Thanks for your review!',
        ], 201);
    }
}
