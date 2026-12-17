<?php
/**
 * Ensures the session is writable.
 * Works both when the session has never been started and when it was started with read_and_close.
 */
function ensureSessionWritable(): void
{
    // If the session is closed (common after read_and_close) -> reopen it
    if (session_status() === PHP_SESSION_NONE) {
        // Use the same cookie settings as the rest of the application
        $cookieConfig = configValue('cookieConfig');

        session_start([
            'cookie_domain'   => $cookieConfig['cookieDomain'],
            'cookie_path'     => $cookieConfig['cookiePath'],
            'cookie_secure'   => $cookieConfig['cookieSecure'],
            'cookie_httponly' => $cookieConfig['cookieHttpOnly'],
            'cookie_samesite' => $cookieConfig['cookieSameSite'],
        ]);
    }
}
