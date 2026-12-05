<?php
/**
 * AuthMiddleware: guards for the JSON API.
 * Call one at the top of any controller/endpoint that needs protection.
 *
 *   AuthMiddleware::requireLogin();
 *   AuthMiddleware::requireVendor();
 *
 * On failure it sends a JSON error and stops the request.
 *
 * Every guard re-reads the user from the database, so a suspended account, a
 * newly approved vendor or a linked Ashesi email takes effect on the very next
 * request instead of waiting for the session to end.
 */
// Access control happens HERE, on the server. Hiding a button in the page is not security:
// anyone can type the URL or call the API directly, so every protected endpoint runs a guard.
require_once __DIR__ . '/../Core/Session.php';

use App\Models\User;

class AuthMiddleware
{
    /**
     * Must be logged in (any role) and still active.
     * Returns the user array with fresh account_type and role.
     */
    public static function requireLogin(): array
    {
        $user = Session::user();   // who is logged in according to the session (null = nobody)
        if ($user === null) {
            $msg = Session::wasExpired()
                ? 'Your session expired. Please log in again.'
                : 'Please log in first.';
            self::fail(401, $msg);   // 401 = not logged in
        }

        // Re-read the account from the database: the session copy could be out of date
        $row = User::findById((int) $user['id']);
        if ($row === null || $row['status'] !== 'active') {   // deleted or suspended by the admin
            Session::destroy();                                // log them out straight away
            self::fail(401, 'Your account is not available. Please log in again.');
        }

        // Use the FRESH values from the database, never what the browser says
        $user['account_type'] = $row['account_type'];
        $user['role']         = User::effectiveRole((int) $row['id'], (string) $row['role']);
        return $user;
    }

    /** Logged in with a verified @ashesi.edu.gh account. */
    // Used for Campus Resources: guests are blocked even if they type the link.
    public static function requireAshesi(): array
    {
        $user = self::requireLogin();   // first: must be logged in at all
        if (($user['account_type'] ?? '') !== 'ashesi') {
            self::fail(403, 'This feature is for Ashesi accounts only.');   // 403 = logged in but not allowed
        }
        return $user;
    }

    /** Owner of a vendor shop that the admin has approved. */
    // Checks the vendors table (status = 'approved'); pending or suspended shops get 403.
    public static function requireVendor(): array
    {
        $user = self::requireLogin();
        if (!User::isApprovedVendor((int) $user['id'])) {
            self::fail(403, 'Vendor access only.');
        }
        return $user;
    }

    /** Login account of an active resource provider. */
    // Checks the providers table: is this account linked to an active provider?
    public static function requireProvider(): array
    {
        $user = self::requireLogin();
        if (!User::isProvider((int) $user['id'])) {
            self::fail(403, 'Provider access only.');
        }
        return $user;
    }

    // Only users whose users.role column is 'admin'.
    public static function requireAdmin(): array
    {
        $user = self::requireLogin();
        if (($user['role'] ?? '') !== 'admin') {   // role was just re-read from the database in requireLogin()
            self::fail(403, 'Admin access only.');
        }
        return $user;
    }

    // Send a JSON error with the status code and STOP the request (exit), so the protected code never runs.
    private static function fail(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $message]);
        exit;
    }
}

/*
 * Plain-function shortcuts, so teammates can write requireLogin() exactly as
 * the team plan says, instead of AuthMiddleware::requireLogin().
 */
function requireLogin(): array    { return AuthMiddleware::requireLogin(); }      // any logged-in, active user
function requireAshesi(): array   { return AuthMiddleware::requireAshesi(); }     // Ashesi accounts only
function requireVendor(): array   { return AuthMiddleware::requireVendor(); }     // approved vendors only
function requireProvider(): array { return AuthMiddleware::requireProvider(); }   // resource providers only
function requireAdmin(): array    { return AuthMiddleware::requireAdmin(); }      // admins only
