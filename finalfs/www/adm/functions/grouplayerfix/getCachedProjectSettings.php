<?php

// Helper function: Fetch cached or fresh GetProjectSettings XML
function getCachedProjectSettings($qgisUrl) {
    $cacheKey = 'qgis_project_settings_' . md5($qgisUrl);  // GROK: Unique key per server URL
    $defaultTtl = 600;  // seconds (10 min) if ttl is missing from query

    // Get TTL from the current request (dynamic per call)
    $ttl = $defaultTtl;
    if (isset($_GET['ttl']) && is_numeric($_GET['ttl']) && $_GET['ttl'] > 0) {
        $ttl = (int)$_GET['ttl'];
    }

    // Try APCu first (fastest)
    if (function_exists('apcu_fetch')) {
        $cached = apcu_fetch($cacheKey);
        if ($cached !== false) {
            // error_log("Cache hit (APCu) för GetProjectSettings");
            return $cached;
        }
    }

    // Fallback: File-based cache
    $cacheFile = sys_get_temp_dir() . '/' . $cacheKey . '.xml.cache';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $content = file_get_contents($cacheFile);
        // error_log("Cache hit (fil) för GetProjectSettings");
        return $content;
    }

    // Cache miss → fetch from QGIS
    $projectParams = [
        'SERVICE' => 'WMS',
        'REQUEST' => 'GetProjectSettings',
    ];
    $response = forwardToQgisServer($qgisUrl, $projectParams);

    $httpCode = (int) ($response['headers']['http_code'] ?? 0);
    if ($httpCode >= 200 && $httpCode < 300) {
        $xmlContent = $response['body'];

        // Store in APCu if available
        if (function_exists('apcu_store')) {
            apcu_store($cacheKey, $xmlContent, $ttl);
        }

        // Store in file as fallback
        file_put_contents($cacheFile, $xmlContent);

        // error_log("Cache miss - hämtade och cachade GetProjectSettings (TTL: $ttl s)");
        return $xmlContent;
    }

    // On error from QGIS → return raw (no cache)
    // error_log("Cache miss - QGIS-fel, cachar inte");
    return $response['body'];
}
