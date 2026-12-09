<?php
declare(strict_types=1);

/**
 * Checks whether an Origin value is allowed by $allowedOrigins.
 * Supports '*', exact origins ('https://kartor.example.com'),
 * wildcard with scheme ('https://*.example.com'), and wildcard
 * without scheme ('*.example.com', matching both http and https).
 *
 * @param array<int, string> $allowedOrigins
 */
function isOriginAllowed(string $origin, array $allowedOrigins): bool
{
    if ($origin === '') {
        return true;
    }

    if (strpos($origin, "\r") !== false || strpos($origin, "\n") !== false) {
        return false;
    }

    if (in_array('*', $allowedOrigins, true)) {
        return true;
    }

    $normalizedOrigin = rtrim($origin, '/');
    $parts = parse_url($normalizedOrigin);
    $originScheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
    $originHost = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

    foreach ($allowedOrigins as $allowed) {
        if (!is_string($allowed)) {
            continue;
        }
        $normalizedAllowed = rtrim(trim($allowed), '/');
        if ($normalizedAllowed === '') {
            continue;
        }

        if ($normalizedAllowed === $normalizedOrigin) {
            return true;
        }

        if (preg_match('#^(https?)://\*\.(.+)$#i', $normalizedAllowed, $match) === 1) {
            $allowedScheme = strtolower($match[1]);
            $allowedDomain = $match[2];
            if ($originScheme === $allowedScheme && $originHost !== '' && isHostInDomain($originHost, $allowedDomain)) {
                return true;
            }
            continue;
        }

        if (strpos($normalizedAllowed, '*.') === 0) {
            $allowedDomain = substr($normalizedAllowed, 2);
            if (($originScheme === 'http' || $originScheme === 'https') && $originHost !== '' && isHostInDomain($originHost, $allowedDomain)) {
                return true;
            }
        }
    }

    return false;
}
