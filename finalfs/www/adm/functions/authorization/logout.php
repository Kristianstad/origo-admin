<?php
function logout()
{
    $cookieConfig = configValue('cookieConfig');

    $cookieName = $cookieConfig['cookieName'];

    // Ensure the session is writable
    ensureSessionWritable();

    // === 1. Properly destroy the session ===
    $_SESSION = [];

    // Remove the PHP session cookie
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();

    // === 2. Remove the authentication cookie + refresh cookie ===
    $options = getCookieOptions(time() - 3600);
    setcookie($cookieName, '', $options);
    setcookie($cookieName . '_last_refresh', '', $options);

    // === 3. Show message ===
    echo '<b>Du är nu utloggad!</b><br>';
    displayLogin();
}
