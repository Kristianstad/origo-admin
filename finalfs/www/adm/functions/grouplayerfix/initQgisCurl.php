<?php
declare(strict_types=1);

// Initializes a cURL handle with shared QGIS Server proxy options.
function initQgisCurl(string $url, array $headers = [], array $extraOptions = []): CurlHandle
{
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER    => true,
        CURLOPT_HEADER            => true,
        CURLOPT_TIMEOUT           => 60,
        CURLOPT_CONNECTTIMEOUT    => 25,
        CURLOPT_DNS_CACHE_TIMEOUT => 3600,
        CURLOPT_SSL_VERIFYPEER    => false,
        CURLOPT_SSL_VERIFYHOST    => false,
        CURLOPT_IPRESOLVE         => CURL_IPRESOLVE_V4,
        CURLOPT_HTTPHEADER        => $headers,
    ];
    foreach ($extraOptions as $key => $value) {
        $options[$key] = $value;
    }
    curl_setopt_array($ch, $options);
    return $ch;
}
