<?php

// Helper function: Fetch cached or fresh describeFeatureType JSON for a single layer
function getCachedDescribeFeatureType($qgisUrl, $typeName) {
    $cacheFile = 'qgis_describe_' . md5($qgisUrl . '|' . $typeName . '|json') . '.json.cache';
    $cached = grouplayerfixCacheRead($cacheFile, grouplayerfixCacheTtl());
    if ($cached !== null) {
        return $cached;
    }

    // Miss → fetch from QGIS
    $descParams = [
        'request' => 'describeFeatureType',
        'outputFormat' => 'application/json',
        'service' => 'WFS',
        'typeName' => $typeName,
    ];

    $response = forwardToQgisServer($qgisUrl, $descParams);

    $httpCode = (int) ($response['headers']['http_code'] ?? 0);
    if ($httpCode >= 200 && $httpCode < 300) {
        $jsonContent = $response['body'];
        grouplayerfixCacheWrite($cacheFile, $jsonContent);
        return $jsonContent;
    }

    // Error → do not cache
    return $response['body'];
}
