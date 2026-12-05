<?php
declare(strict_types=1);

namespace App\Core;

/** Minimal .env reader. Values live in memory only; nothing is exposed to the browser. */
// Why .env: passwords and keys stay out of the code, so they never end up on GitHub.
final class Env
{
    // key => value pairs read from .env (e.g. 'DB_PASS' => 'secret'); private so only get() can read them
    private static array $vars = [];

    // Read the .env file line by line and remember each KEY=value pair.
    public static function load(string $path): void
    {
        if (!is_file($path)) {   // no .env file: keep going with the defaults
            return;
        }
        // file() gives an array of lines; the flags drop line endings and empty lines
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            // skip blank lines, comments (#...) and lines that have no "="
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);               // split at the FIRST "=" only (values may contain "=")
            self::$vars[trim($key)] = trim(trim($value), "\"'");    // store it, removing spaces and surrounding quotes
        }
    }

    // Read one setting, e.g. Env::get('DB_HOST', '127.0.0.1'). The second value is used when the key is missing.
    public static function get(string $key, ?string $default = null): ?string
    {
        return self::$vars[$key] ?? $default;   // ?? = "use the default if this key is not set"
    }
}
