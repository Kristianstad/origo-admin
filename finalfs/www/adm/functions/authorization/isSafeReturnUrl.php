<?php
/**
 * Simple whitelist check to prevent open redirects.
 * Customize for your domains/paths.
 */
function isSafeReturnUrl(string $url): bool
{
    $parsed = parse_url($url);
    if ($parsed === false) {
        return false;
    }

    // Allow only relative paths or the same host
    if (!isset($parsed['host'])) {
        // Relative URL – OK
        return true;
    }

    $allowedHosts = [
        $_SERVER['HTTP_HOST'] ?? '',
        // add more allowed hosts here if needed
    ];

    return in_array($parsed['host'], $allowedHosts, true);
}
