<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Every API endpoint answers through this class.
 *   success: { "success": true,  "data": ..., "meta": {...} }   (meta is optional: paging info for lists)
 *   error:   { "success": false, "error": "..." }
 * Both send the HTTP status code and stop the script.
 */
// REST idea: one fixed JSON shape for every reply, so the front-end JS always knows what to expect.
final class Response
{
    // Send a successful JSON reply. $status is usually 200 (OK) or 201 (Created).
    public static function success(mixed $data = null, int $status = 200, ?array $meta = null): void
    {
        $payload = ['success' => true, 'data' => $data];   // the actual result goes under "data"
        if ($meta !== null) {
            $payload['meta'] = $meta;                         // extra info such as page number / total
        }
        self::send($payload, $status);
    }

    // Send an error JSON reply. Status codes: 400 bad input, 401 not logged in, 403 not allowed, 404 not found.
    public static function error(string $message, int $status = 400): void
    {
        self::send(['success' => false, 'error' => $message], $status);
    }

    // Shared by success() and error(): set headers, print the JSON and stop.
    private static function send(array $payload, int $status): void
    {
        http_response_code($status);                                  // the HTTP status the browser sees (200, 404, ...)
        header('Content-Type: application/json; charset=utf-8');      // tells the browser this body is JSON
        header('X-Content-Type-Options: nosniff');                    // security: browser must not guess another type (e.g. run it as HTML)
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);   // PHP array -> JSON text
        exit;                                                         // stop here so nothing else gets printed after the JSON
    }
}
