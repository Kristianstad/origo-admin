<?php
// Fetches a URL and extracts the HTTP status code from $http_response_header.
// Retries the request on transient server errors (5xx) or if the request
// failed completely, up to $maxAttempts times. 4xx and other "real"
// errors are NOT retried, as they are unlikely to resolve by retrying,
// and an extra request would only add unnecessary load to the backend pool.
function fetchWithStatus($url, $context, $maxAttempts = 2)
{
    $attempt = 0;
    $content = false;
    $statusCode = 0;

    while ($attempt < $maxAttempts)
    {
        $attempt++;
        $content = @file_get_contents($url, false, $context);

        $statusCode = 0;
        if (!empty($http_response_header))
        {
            // First line looks like "HTTP/1.1 200 OK"
            foreach ($http_response_header as $header)
            {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $matches))
                {
                    $statusCode = (int)$matches[1];
                    break;
                }
            }
        }

        $isServerError = ($statusCode >= 500 && $statusCode < 600);
        if ($content !== false && !$isServerError)
        {
            break;
        }

        // Wait briefly before the next attempt so we don't immediately hit
        // an already loaded backend again. Only if another attempt will
        // actually be made (i.e., not after the last iteration).
        if ($attempt < $maxAttempts)
        {
            usleep(150000); // 150 ms
        }
    }

    return array('content' => $content, 'status' => $statusCode);
}
