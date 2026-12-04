<?php
declare(strict_types=1);

/**
 * Kontrollerar om ett Origin-värde tillåts av $allowedOrigins.
 * Stöder '*', exakta ursprung ('https://kartor.example.com'),
 * wildcard med protokoll ('https://*.example.com') samt wildcard
 * utan protokoll ('*.example.com', matchar både http och https).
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
