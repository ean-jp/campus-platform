<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use Throwable;

/**
 * Handles all email notifications for the Vendor ecosystem:
 *  1. Application email to admin (with secure 1-click Approve button)
 *  2. Approval congratulations email to the vendor
 *  3. New order placed email to the vendor
 *  4. Order completed email to the vendor
 *  5. New review / rating received email to the vendor
 */
final class VendorMailService
{
    /** Base URL of the public web root */
    public static function siteUrl(string $path = ''): string
    {
        $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $path = ltrim($path, '/');
        return "{$proto}://{$host}/campus-platform-fused/public/{$path}";
    }

    /** Generate secure HMAC approval token for a vendor application */
    public static function generateApprovalToken(int $vendorId): string
    {
        $secret = (string) (Env::get('MAIL_PASS') ?: 'campus_platform_secret_key');
        return hash_hmac('sha256', "approve_vendor_{$vendorId}", $secret);
    }

    /** Validate HMAC approval token */
    public static function verifyApprovalToken(int $vendorId, string $token): bool
    {
        $expected = self::generateApprovalToken($vendorId);
        return hash_equals($expected, $token);
    }

    /**
     * Send email via PHPMailer over SMTP
     */
    public static function send(string $to, string $toName, string $subject, string $htmlBody, string $altText = ''): bool
    {
        $host = trim((string) Env::get('MAIL_HOST', ''));
        if ($host === '') {
            error_log("[DEV VENDOR MAIL] to={$to} subject={$subject}");
            return true;
        }

        $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
        $autoload = $base . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            error_log('VendorMailService: vendor/autoload.php not found');
            return false;
        }
        require_once $autoload;

        $encryption = strtolower(trim((string) Env::get('MAIL_ENCRYPTION', 'tls')));
        $user = (string) Env::get('MAIL_USER', '');
        $from = (string) Env::get('MAIL_FROM', '') ?: $user;
        if ($from === '') {
            $from = 'no-reply@campus-platform.test';
        }

        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host    = $host;
            $mail->Port    = (int) Env::get('MAIL_PORT', '587');
            $mail->Timeout = 15;
            $mail->CharSet = 'UTF-8';

            if ($encryption === 'ssl' || $encryption === 'smtps') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'none' || $encryption === '') {
                $mail->SMTPSecure  = '';
                $mail->SMTPAutoTLS = false;
            } else {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mail->SMTPAuth = $user !== '';
            if ($mail->SMTPAuth) {
                $mail->Username = $user;
                $mail->Password = (string) Env::get('MAIL_PASS', '');
            }

            $mail->setFrom($from, (string) Env::get('MAIL_FROM_NAME', 'Campus Platform'));
            $mail->addReplyTo($from, (string) Env::get('MAIL_FROM_NAME', 'Campus Platform'));
            $mail->addAddress($to, $toName);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $altText ?: strip_tags($htmlBody);

            $mail->send();
            return true;
        } catch (Throwable $e) {
            error_log('VendorMailService error sending to ' . $to . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 1. Application notification sent to the App's email (Admin)
     */
    public static function sendApplicationReceivedAdmin(array $vendor, array $user): bool
    {
        $adminEmail = (string) (Env::get('MAIL_USER') ?: 'ivan.addo67@gmail.com');
        $shopName   = htmlspecialchars($vendor['shop_name'] ?? 'Shop', ENT_QUOTES, 'UTF-8');
        $userName   = htmlspecialchars($user['name'] ?? $user['full_name'] ?? 'Applicant', ENT_QUOTES, 'UTF-8');
        $userEmail  = htmlspecialchars($user['email'] ?? '', ENT_QUOTES, 'UTF-8');
        $phone      = htmlspecialchars($vendor['phone'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
        $location   = htmlspecialchars($vendor['location'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
        $type       = ($vendor['vendor_type'] ?? '') === 'student' ? 'Student Seller' : 'Off-Campus Business';
        $desc       = nl2br(htmlspecialchars($vendor['description'] ?? '', ENT_QUOTES, 'UTF-8'));

        $vendorId    = (int) $vendor['id'];
        $token       = self::generateApprovalToken($vendorId);
        $approveUrl  = self::siteUrl("api/v1/vendor/approve?id={$vendorId}&token={$token}");

        $html = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e7e4de; border-radius: 12px; overflow: hidden;'>
          <div style='background: #AD3537; padding: 24px; text-align: center; color: #ffffff;'>
            <h2 style='margin: 0; font-size: 22px; font-weight: 700;'>Ashesi Campus Platform</h2>
            <p style='margin: 6px 0 0; opacity: 0.9; font-size: 14px;'>New Vendor Application Review</p>
          </div>
          <div style='padding: 28px 24px;'>
            <p style='font-size: 16px; color: #111; margin-top: 0;'>Hello Admin,</p>
            <p style='font-size: 15px; color: #444; line-height: 1.5;'>
              A new vendor application has been submitted on the Campus Platform and is waiting for your review.
            </p>
            <div style='background: #f7f6f3; border-radius: 10px; padding: 18px; margin: 20px 0;'>
              <table style='width: 100%; border-collapse: collapse; font-size: 14px;'>
                <tr><td style='padding: 6px 0; color: #666; width: 130px;'>Shop Name:</td><td style='font-weight: 700; color: #111;'>{$shopName}</td></tr>
                <tr><td style='padding: 6px 0; color: #666;'>Applicant:</td><td style='color: #111;'>{$userName} ({$userEmail})</td></tr>
                <tr><td style='padding: 6px 0; color: #666;'>Vendor Type:</td><td style='color: #111;'>{$type}</td></tr>
                <tr><td style='padding: 6px 0; color: #666;'>Contact Phone:</td><td style='color: #111;'>{$phone}</td></tr>
                <tr><td style='padding: 6px 0; color: #666;'>Pickup Spot:</td><td style='color: #111;'>{$location}</td></tr>
                <tr><td style='padding: 6px 0; color: #666; vertical-align: top;'>Description:</td><td style='color: #111; line-height: 1.4;'>{$desc}</td></tr>
              </table>
            </div>
            <div style='text-align: center; margin: 30px 0 10px;'>
              <a href='{$approveUrl}' style='display: inline-block; background: #AD3537; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 15px; padding: 14px 32px; border-radius: 8px; box-shadow: 0 4px 12px rgba(173,53,55,0.3);'>
                Approve Vendor Shop
              </a>
            </div>
            <p style='font-size: 12.5px; color: #888; text-align: center; margin-top: 16px;'>
              Clicking the button above instantly approves the shop and emails the vendor that they are eligible to start selling.
            </p>
          </div>
          <div style='background: #f7f6f3; padding: 16px 24px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #e7e4de;'>
            © " . date('Y') . " Ashesi University · Campus Platform Automated System
          </div>
        </div>";

        return self::send($adminEmail, 'Campus Platform Admin', "[Campus Platform] New Vendor Application: {$vendor['shop_name']}", $html);
    }

    /**
     * 2. Approval email sent to Vendor
     */
    public static function sendVendorApproved(string $vendorEmail, string $vendorName, string $shopName): bool
    {
        $shop = htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8');
        $name = htmlspecialchars($vendorName, ENT_QUOTES, 'UTF-8');
        $dashboardUrl = self::siteUrl('vendor/index.html');

        $html = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e7e4de; border-radius: 12px; overflow: hidden;'>
          <div style='background: #AD3537; padding: 24px; text-align: center; color: #ffffff;'>
            <h2 style='margin: 0; font-size: 22px; font-weight: 700;'>Ashesi Campus Platform</h2>
            <p style='margin: 6px 0 0; opacity: 0.9; font-size: 14px;'>Shop Application Approved</p>
          </div>
          <div style='padding: 28px 24px;'>
            <p style='font-size: 16px; color: #111; margin-top: 0;'>Hello {$name},</p>
            <p style='font-size: 15px; color: #444; line-height: 1.5;'>
              Great news! Your shop application for <strong style='color:#111;'>{$shop}</strong> has been reviewed and <strong>approved</strong> by the Ashesi administration.
            </p>
            <p style='font-size: 15px; color: #444; line-height: 1.5;'>
              You are now fully eligible to list your products, manage inventory, and start receiving orders from students and staff across the Ashesi community.
            </p>
            <div style='text-align: center; margin: 30px 0 20px;'>
              <a href='{$dashboardUrl}' style='display: inline-block; background: #AD3537; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 15px; padding: 14px 32px; border-radius: 8px; box-shadow: 0 4px 12px rgba(173,53,55,0.3);'>
                Open Vendor Dashboard
              </a>
            </div>
            <div style='background: #f7f6f3; border-radius: 10px; padding: 16px; margin-top: 20px; font-size: 13.5px; color: #555;'>
              <strong>Next steps:</strong>
              <ul style='margin: 8px 0 0; padding-left: 20px;'>
                <li>Upload your first products with photos, prices, and stock numbers.</li>
                <li>Set your opening hours and pickup spots in your shop profile.</li>
                <li>Watch out for order alerts right on your phone!</li>
              </ul>
            </div>
          </div>
          <div style='background: #f7f6f3; padding: 16px 24px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #e7e4de;'>
            © " . date('Y') . " Ashesi University · Campus Platform
          </div>
        </div>";

        return self::send($vendorEmail, $vendorName, "[Campus Platform] Your vendor application for '{$shopName}' has been approved", $html);
    }

    /**
     * 3. New order placed email sent to Vendor
     */
    public static function sendNewOrderToVendor(
        string $vendorEmail,
        string $vendorName,
        int $orderId,
        string $shopName,
        string $buyerName,
        array $items,
        string|float|int $total,
        string $fulfilment
    ): bool {
        // Format numeric totals as GH₵ strings so callers can pass float or formatted text.
        $totalText = is_numeric($total) ? 'GH₵ ' . number_format((float) $total, 2) : (string) $total;
        $shop = htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8');
        $buyer = htmlspecialchars($buyerName, ENT_QUOTES, 'UTF-8');
        $orderUrl = self::siteUrl("vendor/orders.html#order-{$orderId}");
        $fulfilmentText = ucfirst($fulfilment);

        // Build itemized rows with quantity, item name, and formatted line total.
        $itemsRows = '';
        foreach ($items as $item) {
            $name = htmlspecialchars($item['item_name'] ?? $item['name'] ?? 'Item', ENT_QUOTES, 'UTF-8');
            $qty  = (int) ($item['quantity'] ?? 1);
            $rawLine = $item['line_total'] ?? '';
            $lineTotal = htmlspecialchars(is_numeric($rawLine) ? 'GH₵ ' . number_format((float) $rawLine, 2) : (string) $rawLine, ENT_QUOTES, 'UTF-8');
            $itemsRows .= "
            <tr>
              <td style='padding: 8px 0; border-bottom: 1px dashed #e7e4de; color: #222;'>{$qty} × {$name}</td>
              <td style='padding: 8px 0; border-bottom: 1px dashed #e7e4de; text-align: right; font-weight: 600; color: #222;'>{$lineTotal}</td>
            </tr>";
        }

        $html = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e7e4de; border-radius: 12px; overflow: hidden;'>
          <div style='background: #AD3537; padding: 24px; text-align: center; color: #ffffff;'>
            <h2 style='margin: 0; font-size: 22px; font-weight: 700;'>Ashesi Campus Platform</h2>
            <p style='margin: 6px 0 0; opacity: 0.9; font-size: 14px;'>New Order Received</p>
          </div>
          <div style='padding: 28px 24px;'>
            <p style='font-size: 16px; color: #111; margin-top: 0;'>Hello {$shop},</p>
            <p style='font-size: 15px; color: #444; line-height: 1.5;'>
              You have received a new order <strong style='color:#111;'>#{$orderId}</strong> from <strong>{$buyer}</strong>!
            </p>
            <div style='background: #f7f6f3; border-radius: 10px; padding: 18px; margin: 20px 0;'>
              <table style='width: 100%; border-collapse: collapse; font-size: 14px;'>
                {$itemsRows}
                <tr>
                  <td style='padding: 12px 0 0; font-weight: 700; color: #111; font-size: 15px;'>Total:</td>
                  <td style='padding: 12px 0 0; font-weight: 800; color: #AD3537; font-size: 16px; text-align: right;'>{$totalText}</td>
                </tr>
                <tr>
                  <td style='padding: 8px 0 0; color: #666;'>Fulfilment:</td>
                  <td style='padding: 8px 0 0; font-weight: 600; color: #111; text-align: right;'>{$fulfilmentText}</td>
                </tr>
              </table>
            </div>
            <div style='text-align: center; margin: 26px 0 10px;'>
              <a href='{$orderUrl}' style='display: inline-block; background: #AD3537; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 15px; padding: 13px 28px; border-radius: 8px; box-shadow: 0 4px 12px rgba(173,53,55,0.3);'>
                View & Prepare Order #{$orderId}
              </a>
            </div>
          </div>
          <div style='background: #f7f6f3; padding: 16px 24px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #e7e4de;'>
            © " . date('Y') . " Ashesi University · Campus Platform
          </div>
        </div>";

        return self::send($vendorEmail, $vendorName, "New Order Placed: #{$orderId} on {$shopName}", $html);
    }

    /**
     * 4. Order completed email sent to Vendor
     */
    public static function sendOrderCompletedToVendor(
        string $vendorEmail,
        string $vendorName,
        int $orderId,
        string $shopName,
        string $total
    ): bool {
        $shop = htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8');
        $salesUrl = self::siteUrl('vendor/sales.html');

        $html = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e7e4de; border-radius: 12px; overflow: hidden;'>
          <div style='background: #111111; padding: 24px; text-align: center; color: #ffffff;'>
            <h2 style='margin: 0; font-size: 22px; font-weight: 700;'>Ashesi Campus Platform</h2>
            <p style='margin: 6px 0 0; opacity: 0.9; font-size: 14px;'>Order Successfully Completed</p>
          </div>
          <div style='padding: 28px 24px;'>
            <p style='font-size: 16px; color: #111; margin-top: 0;'>Hello {$shop},</p>
            <p style='font-size: 15px; color: #444; line-height: 1.5;'>
              Order <strong style='color:#111;'>#{$orderId}</strong> has been marked as <strong>Completed</strong>!
            </p>
            <div style='background: #f7f6f3; border-radius: 10px; padding: 18px; margin: 20px 0; text-align: center;'>
              <span style='font-size: 13px; color: #666; text-transform: uppercase; letter-spacing: 1px; font-weight: 700;'>Completed Order Value</span>
              <div style='font-size: 28px; font-weight: 800; color: #AD3537; margin-top: 4px;'>{$total}</div>
            </div>
            <p style='font-size: 14px; color: #555; line-height: 1.5;'>
              This order is now recorded in your daily and monthly performance metrics. The buyer can now leave a rating and review for your shop!
            </p>
            <div style='text-align: center; margin: 26px 0 10px;'>
              <a href='{$salesUrl}' style='display: inline-block; background: #111; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 15px; padding: 13px 28px; border-radius: 8px;'>
                View Sales Report
              </a>
            </div>
          </div>
          <div style='background: #f7f6f3; padding: 16px 24px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #e7e4de;'>
            © " . date('Y') . " Ashesi University · Campus Platform
          </div>
        </div>";

        return self::send($vendorEmail, $vendorName, "Order #{$orderId} Completed - {$shopName}", $html);
    }

    /**
     * 5. New review / rating received email sent to Vendor
     */
    public static function sendNewReviewToVendor(
        string $vendorEmail,
        string $vendorName,
        string $shopName,
        string $itemName,
        int $rating,
        ?string $comment,
        string $reviewerName
    ): bool {
        $shop = htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8');
        $item = htmlspecialchars($itemName, ENT_QUOTES, 'UTF-8');
        $reviewer = htmlspecialchars($reviewerName, ENT_QUOTES, 'UTF-8');
        $commentText = $comment ? nl2br(htmlspecialchars($comment, ENT_QUOTES, 'UTF-8')) : '<em>No written comment provided.</em>';
        $stars = str_repeat('★', max(1, min(5, $rating))) . str_repeat('☆', 5 - max(1, min(5, $rating)));
        $dashboardUrl = self::siteUrl('vendor/index.html');

        $html = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e7e4de; border-radius: 12px; overflow: hidden;'>
          <div style='background: #AD3537; padding: 24px; text-align: center; color: #ffffff;'>
            <h2 style='margin: 0; font-size: 22px; font-weight: 700;'>Ashesi Campus Platform</h2>
            <p style='margin: 6px 0 0; opacity: 0.9; font-size: 14px;'>New Customer Review</p>
          </div>
          <div style='padding: 28px 24px;'>
            <p style='font-size: 16px; color: #111; margin-top: 0;'>Hello {$shop},</p>
            <p style='font-size: 15px; color: #444; line-height: 1.5;'>
              A customer ({$reviewer}) just left a review on your listing <strong style='color:#111;'>{$item}</strong>!
            </p>
            <div style='background: #f7f6f3; border-radius: 10px; padding: 18px; margin: 20px 0;'>
              <div style='font-size: 22px; color: #eab308; letter-spacing: 2px;'>{$stars} <span style='font-size: 15px; font-weight: 700; color: #111;'>({$rating} / 5)</span></div>
              <div style='margin-top: 10px; font-size: 14.5px; color: #333; line-height: 1.5;'>{$commentText}</div>
            </div>
            <div style='text-align: center; margin: 26px 0 10px;'>
              <a href='{$dashboardUrl}' style='display: inline-block; background: #AD3537; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 15px; padding: 13px 28px; border-radius: 8px;'>
                Open Vendor Dashboard
              </a>
            </div>
          </div>
          <div style='background: #f7f6f3; padding: 16px 24px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #e7e4de;'>
            © " . date('Y') . " Ashesi University · Campus Platform
          </div>
        </div>";

        return self::send($vendorEmail, $vendorName, "New {$rating}★ Rating on {$itemName} - {$shopName}", $html);
    }

    /**
     * 6. Order confirmation email sent to the Student / Buyer after checkout.
     * Includes itemized receipt, fulfilment info, and the 4-digit pickup code.
     */
    public static function sendOrderConfirmationToBuyer(
        string $buyerEmail,
        string $buyerName,
        int $orderId,
        string $shopName,
        array $items,
        string|float|int $total,
        string $fulfilment,
        string $pickupCode,
        ?string $deliverySpot = null
    ): bool {
        // Escape dynamic fields and format numeric total/line totals as GH₵ strings.
        $totalText = is_numeric($total) ? 'GH₵ ' . number_format((float) $total, 2) : (string) $total;
        $name = htmlspecialchars($buyerName ?: 'Customer', ENT_QUOTES, 'UTF-8');
        $shop = htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8');
        $code = htmlspecialchars($pickupCode, ENT_QUOTES, 'UTF-8');
        $trackUrl = self::siteUrl("shop/order.html?id={$orderId}");
        $fulfilmentText = $fulfilment === 'delivery' && $deliverySpot
            ? 'Delivery (' . htmlspecialchars($deliverySpot, ENT_QUOTES, 'UTF-8') . ')'
            : 'Campus Pickup';

        // Build itemized receipt rows with quantity, item name, and line total.
        $itemsRows = '';
        foreach ($items as $item) {
            $itemName = htmlspecialchars($item['item_name'] ?? $item['name'] ?? 'Item', ENT_QUOTES, 'UTF-8');
            $qty = (int) ($item['quantity'] ?? 1);
            $rawLine = $item['line_total'] ?? '';
            $lineTotal = htmlspecialchars(is_numeric($rawLine) ? 'GH₵ ' . number_format((float) $rawLine, 2) : (string) $rawLine, ENT_QUOTES, 'UTF-8');
            $itemsRows .= "
            <tr>
              <td style='padding: 8px 0; border-bottom: 1px dashed #e7e4de; color: #222;'>{$qty} × {$itemName}</td>
              <td style='padding: 8px 0; border-bottom: 1px dashed #e7e4de; text-align: right; font-weight: 600; color: #222;'>{$lineTotal}</td>
            </tr>";
        }

        // Compose the Ashesi-branded order confirmation email with pickup verification code.
        $html = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e7e4de; border-radius: 12px; overflow: hidden;'>
          <div style='background: #AD3537; padding: 24px; text-align: center; color: #ffffff;'>
            <h2 style='margin: 0; font-size: 22px; font-weight: 700;'>Ashesi Campus Platform</h2>
            <p style='margin: 6px 0 0; opacity: 0.9; font-size: 14px;'>Order Confirmation #{$orderId}</p>
          </div>
          <div style='padding: 28px 24px;'>
            <p style='font-size: 16px; color: #111; margin-top: 0;'>Hi {$name},</p>
            <p style='font-size: 15px; color: #444; line-height: 1.5;'>
              Your order <strong style='color:#111;'>#{$orderId}</strong> from <strong>{$shop}</strong> has been placed!
            </p>
            <div style='background: #f9ecec; border: 1px solid #f2d5d5; border-radius: 10px; padding: 16px; margin: 18px 0; text-align: center;'>
              <div style='font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #AD3537;'>Your 4-Digit Pickup Code</div>
              <div style='font-size: 30px; font-weight: 800; letter-spacing: 6px; color: #111; margin-top: 4px;'>{$code}</div>
              <div style='font-size: 12.5px; color: #555; margin-top: 4px;'>Share this code with the vendor when collecting your order.</div>
            </div>
            <div style='background: #f7f6f3; border-radius: 10px; padding: 18px; margin: 20px 0;'>
              <table style='width: 100%; border-collapse: collapse; font-size: 14px;'>
                {$itemsRows}
                <tr>
                  <td style='padding: 12px 0 0; font-weight: 700; color: #111; font-size: 15px;'>Total (Pay on Delivery/Pickup):</td>
                  <td style='padding: 12px 0 0; font-weight: 800; color: #AD3537; font-size: 16px; text-align: right;'>{$totalText}</td>
                </tr>
                <tr>
                  <td style='padding: 8px 0 0; color: #666;'>Fulfilment:</td>
                  <td style='padding: 8px 0 0; font-weight: 600; color: #111; text-align: right;'>{$fulfilmentText}</td>
                </tr>
              </table>
            </div>
            <div style='text-align: center; margin: 26px 0 10px;'>
              <a href='{$trackUrl}' style='display: inline-block; background: #AD3537; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 15px; padding: 13px 28px; border-radius: 8px; box-shadow: 0 4px 12px rgba(173,53,55,0.3);'>
                Track Order #{$orderId}
              </a>
            </div>
          </div>
          <div style='background: #f7f6f3; padding: 16px 24px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #e7e4de;'>
            © " . date('Y') . " Ashesi University · Campus Platform
          </div>
        </div>";

        return self::send($buyerEmail, $buyerName, "[Campus Platform] Order #{$orderId} Confirmed - {$shopName}", $html);
    }
}
