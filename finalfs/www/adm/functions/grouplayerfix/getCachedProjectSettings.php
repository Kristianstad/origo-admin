<?php

// Helper function: Fetch cached or fresh GetProjectSettings XML
function getCachedProjectSettings($qgisUrl) {
    $cacheFile = 'qgis_project_settings_' . md5($qgisUrl) . '.xml.cache';
    $cached = grouplayerfixCacheRead($cacheFile, grouplayerfixCacheTtl());
    if ($cached !== null) {
        return $cached;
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
        grouplayerfixCacheWrite($cacheFile, $xmlContent);
        return $xmlContent;
    }

    // On error from QGIS → return raw (no cache)
    return $response['body'];
}
