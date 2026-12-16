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
        $requestHeaders = ['Accept: application/json, text/xml, */*'];
        if (isset($_SERVER['HTTP_REFERER'])) {
            $requestHeaders[] = 'Referer: ' . $_SERVER['HTTP_REFERER'];
        }
        $ch = initQgisCurl($fullUrl, $requestHeaders, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'QGIS-Proxy/1.0 (via cURL)',
        ]);

        $rawResponse = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $error = curl_error($ch);
        curl_close($ch);

        // Succeeded (200–399) or client error (400–499) → break; retry on network errors and 5xx
        if ($rawResponse !== false && $httpCode > 0 && $httpCode < 500) {
            break;
        }

        $retryCount++;
        $lastError = $error;

        if ($retryCount < $maxRetries) {
            // Backoff: 400ms → 800ms → 1600ms → 3200ms
            usleep(400000 * (1 << ($retryCount - 1)));
            continue;
        }

        // If the last attempt returned a 5xx response, forward it instead of replacing with 502
        if ($rawResponse !== false && $httpCode >= 500) {
            break;
        }

        // All retries failed with network errors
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

    $responseHeaders = ['http_code' => $httpCode];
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
