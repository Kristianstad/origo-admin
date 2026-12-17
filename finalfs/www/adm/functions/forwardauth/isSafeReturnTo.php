<?php

function isSafeReturnTo(string $url): bool {
    $trustedDomain = configValue('trustedDomain');
    $host = parse_url($url, PHP_URL_HOST);
    if (empty($host)) {
        return false;
    }
    return $trustedDomain === '' || isHostInDomain($host, $trustedDomain);
}
