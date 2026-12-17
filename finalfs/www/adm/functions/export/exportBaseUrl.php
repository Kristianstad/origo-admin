<?php

// Takes the hostname from the request but only accepts the trusted domain, so the caller cannot control where map service requests are sent.
function exportBaseUrl(): string
{
    $trustedDomain = configValue('trustedDomain');
    $host = strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '')[0]));
    if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*(:[0-9]{1,5})?$/D', $host)) {
        return '';
    }
    if ($trustedDomain !== '' && !isHostInDomain(explode(':', $host)[0], $trustedDomain)) {
        return '';
    }
    return 'https://'.$host;
}
