<?php
/*
Proxy for QGIS Server with support for describeFeatureType and filters on arbitrary group layers (WMS+WFS)

grouplayerfix.php
 ├─ includeDirectory("./functions/grouplayerfix")   [NOTE: common NOT included, see below]
 ├─ reads $_GET['qgis_url'] – which QGIS server to call
 ├─ parses and validates qgis_url (HTTP/HTTPS, allowed host and port, or relative path)
 └─ three branches depending on request type:
     │
     ├─ [1] WMS GetMap with FILTER on a group layer:
     │    ├─ getCachedProjectSettings($url)      → fetches/caches XML project structure
     │    ├─ getLayerNamesInGroup($xml, $layer)  → recursively: is this a group? if so, which sublayers?
     │    ├─ expands the LAYERS parameter to a comma-separated list of sublayers
     │    ├─ adjusts the FILTER parameter in the same way
     │    └─ forwardToQgisServer($url, $params)  → forwards the modified request
     │
     ├─ [2] WFS describeFeatureType on a group layer:
     │    ├─ getCachedProjectSettings($url)
     │    ├─ getLayerNamesInGroup($xml, $typeName)
     │    ├─ IF not a group → getCachedDescribeFeatureType() for the single layer
     │    └─ IF a group → parallel curl requests (curl_multi) to describeFeatureType
     │         for EACH sublayer simultaneously, with individual retry per request,
     │         then merges all featureTypes into a single response
     │
     └─ [3] All other requests → forwardToQgisServer($url, $params) unchanged
*/

// Expose specific functions
require_once("./functions/includeDirectory.php");
	
// Expose all functions in given folders
//includeDirectory("./functions/common");
includeDirectory("./functions/grouplayerfix");

if (!function_exists('apcu_fetch')) {
    error_log("APCu inte tillgängligt - använder filcache för GetProjectSettings");
}

// Configuration - default fallback URL if qgis_url is missing from query
//$DEFAULT_QGIS_SERVER_URL = 'https://10.3.1.143/qgisserver-internt/ows/kommunagd_mark';
$DEFAULT_QGIS_SERVER_URL = '';

// Read qgis_url from query
$qgis_url = $_GET['qgis_url'] ?? $DEFAULT_QGIS_SERVER_URL;
if (!is_string($qgis_url)) {
    $qgis_url = '';
}

// If relative path → build full URL from the client's request
if (strpos($qgis_url, 'http') !== 0 && strpos($qgis_url, '/') === 0) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $qgis_url = $protocol . $host . $qgis_url;
}

$parsedUrl = false;
try {
    $parsedUrl = parse_url($qgis_url);
} catch (ValueError $error) {
    $parsedUrl = false;
}
$host = is_array($parsedUrl) ? ($parsedUrl['host'] ?? '') : '';
$hostForValidation = str_starts_with($host, '[') && str_ends_with($host, ']')
    ? substr($host, 1, -1)
    : $host;
$validHost = $hostForValidation !== '' && (
    filter_var($hostForValidation, FILTER_VALIDATE_IP) !== false
    || filter_var($hostForValidation, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
);
$port = is_array($parsedUrl) ? ($parsedUrl['port'] ?? null) : null;
$validPort = $port === null || ($port >= 1 && $port <= 65535);
$validUrl = is_array($parsedUrl)
    && in_array(strtolower($parsedUrl['scheme'] ?? ''), array('http', 'https'), true)
    && $validHost
    && !array_key_exists('user', $parsedUrl)
    && !array_key_exists('pass', $parsedUrl)
    && $validPort;

if (!$validUrl) {
    http_response_code(400);
    header('Content-Type: application/json;charset=utf-8');
    echo json_encode([
        'error' => 'Invalid qgis_url. Must be an HTTP/HTTPS URL with a valid host and port, or a relative path starting with /.',
        'example' => '?qgis_url=https://example.com/ows/project or ?qgis_url=/internal/path'
    ]);
    exit;
}

$QGIS_SERVER_URL = $qgis_url;

$params = $_GET;

// ------------------------------------------------------------------------
// Special case 1: WMS GetMap with FILTER on a group layer → expand LAYERS + FILTER
// ------------------------------------------------------------------------
$isGetMapWithFilterOnGroup = 
    isset($params['REQUEST']) && strtoupper($params['REQUEST']) === 'GETMAP' &&
    isset($params['SERVICE']) && strtoupper($params['SERVICE']) === 'WMS' &&
    isset($params['FILTER']) && trim($params['FILTER']) !== '' &&
    (isset($params['LAYERS']) || isset($params['layers']));

if ($isGetMapWithFilterOnGroup) {
    $layerParamKey = isset($params['LAYERS']) ? 'LAYERS' : 'layers';
    $requestedLayer = $params[$layerParamKey];

    // Fetch cached or fresh project structure
    $projectXmlRaw = getCachedProjectSettings($QGIS_SERVER_URL);

    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($projectXmlRaw);
    if ($xml === false) {
        // GROK: On parse error → forward unchanged instead of crashing
        $response = forwardToQgisServer($QGIS_SERVER_URL, $params);
        echo $response['body'];
        exit;
    }

    $layerNames = getLayerNamesInGroup($xml, $requestedLayer);

    if (!empty($layerNames)) {
        // It is a group → modify LAYERS and FILTER

        $expandedLayers = implode(',', $layerNames);

        // Modify FILTER: replace the group name with a comma-separated list
        // Example: aktuella_evenemang:"start" = '2025-10-09'
        // → aktuella_evenemang_punkt,aktuella_evenemang_linje,aktuella_evenemang_yta:"start" = '2025-10-09'
        $filterValue = $params['FILTER'];
        if (strpos($filterValue, $requestedLayer . ':') === 0) {
            $filterValue = $expandedLayers . substr($filterValue, strlen($requestedLayer));
        }
        // GROK: If the filter does not start with group:name: → leave unchanged (unusual but possible)

        $params[$layerParamKey] = $expandedLayers;
        $params['FILTER'] = $filterValue;

        // GROK: Also update layers if duplicate parameters exist (QGIS sometimes handles both)
        if (isset($params['layers'])) {
            $params['layers'] = $expandedLayers;
        }
    }
    // If not a group → leave $params unchanged
}

// ------------------------------------------------------------------------
// Special case 2: describeFeatureType on group (previous code, unchanged)
// ------------------------------------------------------------------------
$isDescribeFeatureType = isset($params['request']) &&
                         strtolower($params['request']) === 'describefeaturetype' &&
                         isset($params['service']) &&
                         strtoupper($params['service']) === 'WFS' &&
                         isset($params['typeName']);
						 
if ($isDescribeFeatureType) {
    $requestedTypeName = $params['typeName'];

    // Step 1: Fetch cached project structure
    $projectXmlRaw = getCachedProjectSettings($QGIS_SERVER_URL);

    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($projectXmlRaw);
    if ($xml === false) {
        http_response_code(500);
        header('Content-Type: application/json;charset=utf-8');
        echo json_encode(['error' => 'Failed to parse GetProjectSettings XML']);
        exit;
    }

    // Step 2: Check if it is a group
    $layerNames = getLayerNamesInGroup($xml, $requestedTypeName);

    if (empty($layerNames)) {
        // Single layer → cached or fresh describe
        $jsonRaw = getCachedDescribeFeatureType($QGIS_SERVER_URL, $requestedTypeName);
        $json = json_decode($jsonRaw, true);

        header('Content-Type: ' . ($json && isset($json['featureTypes']) ? 'application/vnd.geo+json; charset=utf-8' : 'application/json;charset=utf-8'));
        echo $jsonRaw;
        exit;
    }

    // Group → parallel fetch of describe for all layers
    $combinedFeatureTypes = [];
    $baseResponse = null;
    $contentTypeFromBackend = 'application/json; charset=utf-8';

    // Dynamic TTL for cache in parallel requests
    $ttl = 600;
    if (isset($_GET['ttl']) && is_numeric($_GET['ttl']) && $_GET['ttl'] > 0) {
        $ttl = (int)$_GET['ttl'];
    }

    // Group → parallel fetch of describe for all layers with per-handle retry
    $combinedFeatureTypes = [];
    $baseResponse = null;
    $contentTypeFromBackend = 'application/json; charset=utf-8';

    // Dynamic TTL for cache
    $ttl = 600;
    if (isset($_GET['ttl']) && is_numeric($_GET['ttl']) && $_GET['ttl'] > 0) {
        $ttl = (int)$_GET['ttl'];
    }

    $mh = curl_multi_init();
    $handles = [];          // $layerName => $ch
    $retryCounts = [];      // $layerName => number of retries performed
    $maxRetriesPerHandle = 4;

    // Initialize all handles
    foreach ($layerNames as $layerName) {
        $descParams = [
            'request' => 'describeFeatureType',
            'outputFormat' => 'application/json',
            'service' => 'WFS',
            'typeName' => $layerName,
        ];

        $ch = curl_init($QGIS_SERVER_URL . '?' . http_build_query($descParams));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 25,
            CURLOPT_DNS_CACHE_TIMEOUT => 3600,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,   // GROK: Force IPv4 – avoid IPv6 timeout
            //CURLOPT_STDERR => fopen('/tmp/curl_verbose.log', 'a'),
            //CURLOPT_VERBOSE => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);

        curl_multi_add_handle($mh, $ch);
        $handles[$layerName] = $ch;
        $retryCounts[$layerName] = 0;
    }

    // Main loop: Run until all handles finish
    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh);
    } while ($running > 0);

    // Process all handles – retry if needed
    foreach ($handles as $layerName => $ch) {
        $success = false;
        $attempt = 0;

        while ($attempt < $maxRetriesPerHandle && !$success) {
            $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);  // GROK: Must be called before curl_close
            $raw = curl_multi_getcontent($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);

            if ($raw !== false && $httpCode >= 200 && $httpCode < 300) {
                $success = true;
            } else {
                $attempt++;
                $retryCounts[$layerName] = $attempt;

                if ($attempt < $maxRetriesPerHandle) {
                    // Remove and reinitialize handle for retry
                    curl_multi_remove_handle($mh, $ch);
                    curl_close($ch);

                    // Recreate handle
                    $descParams = [
                        'request' => 'describeFeatureType',
                        'outputFormat' => 'application/json',
                        'service' => 'WFS',
                        'typeName' => $layerName,
                    ];

                    $ch = curl_init($QGIS_SERVER_URL . '?' . http_build_query($descParams));
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_HEADER => true,
                        CURLOPT_TIMEOUT => 60,
                        CURLOPT_CONNECTTIMEOUT => 25,
                        CURLOPT_DNS_CACHE_TIMEOUT => 3600,
                        CURLOPT_SSL_VERIFYPEER => false,
                        CURLOPT_SSL_VERIFYHOST => false,
                        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,   // GROK: Force IPv4 – avoid IPv6 timeout
                        //CURLOPT_STDERR => fopen('/tmp/curl_verbose.log', 'a'),
                        //CURLOPT_VERBOSE => true,
                        CURLOPT_HTTPHEADER => ['Accept: application/json'],
                    ]);

                    curl_multi_add_handle($mh, $ch);
                    $handles[$layerName] = $ch;

                    // Wait briefly before retry
                    usleep(400000 * (1 << ($attempt - 1)));

                    // Re-run multi for this handle
                    $running = 1;
                    do {
                        curl_multi_exec($mh, $running);
                        curl_multi_select($mh);
                    } while ($running > 0);
                }
            }
        }

        // Final parsing of the last attempt
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $body = substr($raw, $headerSize);

        // Cache the response (only on success)
        if ($success) {
            $cacheKey = 'qgis_describe_' . md5($QGIS_SERVER_URL . '|' . $layerName . '|json');
            if (function_exists('apcu_store')) {
                apcu_store($cacheKey, $body, $ttl);
            }
            $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $cacheKey . '.json.cache';
            file_put_contents($cacheFile, $body, LOCK_EX);
        }

        $json = json_decode($body, true);

        if (!$success || json_last_error() !== JSON_ERROR_NONE || !isset($json['featureTypes']) || empty($json['featureTypes'])) {
            // error_log("Lager $layerName misslyckades efter $attempt retries");
            continue;
        }

        // Parse Content-Type (robust variant)
        $headerString = substr($raw, 0, $headerSize);
        $headerLines = preg_split('/\r\n|\r|\n/', $headerString);
        foreach ($headerLines as $line) {
            $lineLower = strtolower(trim($line));
            if (strpos($lineLower, 'content-type:') === 0) {
                $contentTypeFromBackend = trim(substr($line, strpos($line, ':') + 1));
                break;
            }
        }

        if ($baseResponse === null) {
            $baseResponse = $json;
            $combinedFeatureTypes = $json['featureTypes'];
        } else {
            $combinedFeatureTypes = array_merge($combinedFeatureTypes, $json['featureTypes']);
        }
    }

    curl_multi_close($mh);

    if ($baseResponse === null) {
        $baseResponse = [
            'elementFormDefault' => 'qualified',
            'featureTypes' => [],
            'targetNamespace' => 'http://www.qgis.org/gml',
            'targetPrefix' => 'qgs'
        ];
    } else {
        $baseResponse['featureTypes'] = $combinedFeatureTypes;
    }

    header('Content-Type: ' . $contentTypeFromBackend);
    $jsonOutput = json_encode($baseResponse);
    header('Content-Length: ' . strlen($jsonOutput));
    echo $jsonOutput;
    exit;
} else {
    // All other requests → forward directly
    $response = forwardToQgisServer($QGIS_SERVER_URL, $params);
    echo $response['body'];
    exit;
}
