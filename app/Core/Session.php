<?php
/**
 * Session: safe session start, 30-minute idle logout, login/logout helpers.
 * Owner: Person 1 (Login & Security)
 *
 * Usage:
 *   require_once __DIR__ . '/../Core/Session.php';
 *   Session::start();
 */
// How sessions work: the server keeps the user's data in $_SESSION (on the server),
// and the browser only holds a cookie with a random session ID that points to it.
class Session
{
    /** Idle time (seconds) before the user is logged out: 30 minutes. */
    public const IDLE_TIMEOUT = 1800;   // 30 min x 60 s

    private const USER_KEY = 'user';                // $_SESSION['user'] holds the logged-in user
    private const ACTIVITY_KEY = 'last_activity';   // $_SESSION['last_activity'] = time of the last request

    /** True if the last start() ended a session because of inactivity. */
    private static bool $expired = false;

    /** Start the session safely. Safe to call many times. */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {   // already started in this request: nothing to do
            return;
        }

        // Are we on HTTPS? Then the cookie will be marked "secure" (never sent over plain HTTP).
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');

        ini_set('session.use_strict_mode', '1');   // refuse session IDs the server did not create (stops session fixation)
        ini_set('session.use_only_cookies', '1');  // session ID only in a cookie, never in the URL (URLs leak in history/links)

        // Settings for the session cookie, set BEFORE session_start()
        session_set_cookie_params([
            'lifetime' => 0,          // cookie dies when the browser closes
            'path'     => '/',
            'secure'   => $https,     // only sent over HTTPS when available
            'httponly' => true,       // JavaScript cannot read the cookie
            'samesite' => 'Lax',      // basic CSRF protection
        ]);

        session_start();   // reads the session ID cookie and loads $_SESSION (or creates a new session)

        // Idle timeout: log out if no activity for IDLE_TIMEOUT seconds.
        $now = time();
        if (isset($_SESSION[self::ACTIVITY_KEY])
            && ($now - $_SESSION[self::ACTIVITY_KEY]) > self::IDLE_TIMEOUT) {   // more than 30 min since the last request
            self::destroy();
            session_start();           // fresh, empty session
            session_regenerate_id(true);
            self::$expired = true;     // so the error can say "Your session expired"
        }
        $_SESSION[self::ACTIVITY_KEY] = $now;   // every request resets the 30-minute clock
    }

    /**
     * Log a user in.
     * $user keys: id, name, email, role (buyer|vendor|provider|admin),
     *             account_type (ashesi|guest)
     * The role and account_type must come from the server (database), never
     * from the browser.
     */
    public static function login(array $user): void
    {
        self::start();
        session_regenerate_id(true); // stops session fixation
        // (session fixation = attacker plants a known session ID before you log in; a new ID after login makes it useless)
        $_SESSION[self::USER_KEY] = [      // store who is logged in, on the SERVER side
            'id'           => $user['id'],
            'name'         => $user['name'] ?? '',
            'email'        => $user['email'] ?? '',
            'role'         => strtolower($user['role'] ?? 'buyer'),
            'account_type' => strtolower($user['account_type'] ?? 'guest'),
        ];
        $_SESSION[self::ACTIVITY_KEY] = time();
    }

    /** Log out and wipe the session completely. */
    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];                          // 1. empty the session data
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            // 2. delete the cookie in the browser by setting it with a date in the past
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();                       // 3. delete the session file on the server
    }

    /** The logged-in user array, or null. */
    public static function user(): ?array
    {
        self::start();

        // No session user, but a "remember me" cookie: try to log back in from it.
        if (!isset($_SESSION[self::USER_KEY]) && isset($_COOKIE['remember_me'])) {
            $class = '\\App\\Services\\RememberMeService';
            if (class_exists($class)) {
                $restored = $class::restore();   // checks the cookie's token against the hash in the database
                if ($restored !== null) {
                    self::login($restored); // new session ID
                }
            }
        }

        return $_SESSION[self::USER_KEY] ?? null;   // null = nobody is logged in
    }

    // Quick yes/no: is someone logged in?
    public static function isLoggedIn(): bool
    {
        return self::user() !== null;
    }

    /** True if this request's session was just ended for being idle. */
    public static function wasExpired(): bool
    {
        return self::$expired;
    }
}
