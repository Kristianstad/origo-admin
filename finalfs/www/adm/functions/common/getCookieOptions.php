<?php
/**
 * Gemensam cookie-options-generator
 */
function getCookieOptions(int $expires): array
{
    $cookieConfig = configValue('cookieConfig');

    return [
        'expires'  => $expires,
        'path'     => $cookieConfig['cookiePath'],
        'domain'   => $cookieConfig['cookieDomain'],
        'secure'   => $cookieConfig['cookieSecure'],
        'httponly' => $cookieConfig['cookieHttpOnly'],
        'samesite' => $cookieConfig['cookieSameSite'],
    ];
}
