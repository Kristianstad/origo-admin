<?php
declare(strict_types=1);

/**
 * Skickar CORS-headers utifrån constants/allowedOrigins.php.
 * Returnerar true om ursprunget är tillåtet (eller saknar Origin-header), annars false.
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
