<?php

// Helper function: Forward requests to QGIS Server with retries on transient errors
function forwardToQgisServer($url, $params, $maxRetries = 4) {
    $queryString = http_build_query($params);
    $fullUrl = $url . ($queryString ? '?' . $queryString : '');

    $retryCount = 0;
    $lastError = '';
    $rawResponse = '';
    $httpCode = 0;
    $headerSize = 0;

    while ($retryCount < $maxRetries) {
        $ch = curl_init($fullUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);                // GROK: Total timeout 60s – allows time for slow responses
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 25);         // GROK: Increased from 10 → 25s to give DNS more time
        curl_setopt($ch, CURLOPT_DNS_CACHE_TIMEOUT, 3600);    // GROK: Cache DNS responses for 1 hour within the process
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'QGIS-Proxy/1.0 (via cURL)');
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);// GROK: Force IPv4 – avoid IPv6 timeouts
        //curl_setopt($ch, CURLOPT_STDERR, fopen('/tmp/curl_verbose.log', 'a'));
        //curl_setopt($ch, CURLOPT_VERBOSE, true);

        $requestHeaders = ['Accept: application/json, text/xml, */*'];
        if (isset($_SERVER['HTTP_REFERER'])) {
            $requestHeaders[] = 'Referer: ' . $_SERVER['HTTP_REFERER'];
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $requestHeaders);

        $rawResponse = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $error = curl_error($ch);
        curl_close($ch);

        // Succeeded (200–399) or permanent error (400–499) → break the loop
        if ($rawResponse !== false && $httpCode > 0) {
            break;
        }

        $retryCount++;
        $lastError = $error;

        if ($retryCount < $maxRetries) {
            // Backoff: 400ms → 800ms → 1600ms → 3200ms
            usleep(400000 * (1 << ($retryCount - 1)));
            // error_log("Retry $retryCount för URL $fullUrl - fel: $error");
            continue;
        }

        // All retries failed
        http_response_code(502);
        header('Content-Type: application/json;charset=utf-8');
        echo json_encode([
            'error' => 'QGIS Server request failed after retries',
            'http_code' => $httpCode ?: 0,
            'curl_error' => $lastError,
            'url' => $fullUrl,
            'retries_attempted' => $retryCount
        ]);
        exit;
    }

    // Parse headers and body
    $headerString = substr($rawResponse, 0, $headerSize);
    $body = substr($rawResponse, $headerSize);

    $responseHeaders = [];
    $headerLines = preg_split('/\r\n|\r|\n/', $headerString);
    foreach ($headerLines as $line) {
        if (strpos($line, ':') !== false) {
            list($key, $value) = explode(':', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ($key !== '') {
                $responseHeaders[strtolower($key)] = $value;
            }
        }
    }

    // Forward headers (without Content-Length)
    $forwardKeys = ['content-type', 'cache-control', 'expires', 'pragma', 'date', 'last-modified'];
    foreach ($forwardKeys as $key) {
        if (isset($responseHeaders[$key])) {
            header(ucwords($key, '-') . ': ' . $responseHeaders[$key]);
        }
    }

    http_response_code($httpCode);

    return [
        'body'    => $body,
        'headers' => $responseHeaders,
    ];
}
