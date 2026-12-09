<?php
declare(strict_types=1);

/**
 * Sends CORS headers based on constants/allowedOrigins.php.
 * Returns true if the origin is allowed (or no Origin header is present), otherwise false.
 */
function sendCorsHeaders(string $methods = 'GET, POST, OPTIONS', string $headers = 'Content-Type'): bool
{
    require __DIR__ . '/../../constants/allowedOrigins.php';

    if (in_array('*', $allowedOrigins, true)) {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: ' . $methods);
        header('Access-Control-Allow-Headers: ' . $headers);
        return true;
    }

    header('Vary: Origin');

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') {
        return true;
    }

    if (isOriginAllowed($origin, $allowedOrigins)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: ' . $methods);
        header('Access-Control-Allow-Headers: ' . $headers);
        return true;
    }

    return false;
}
