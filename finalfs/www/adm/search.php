<?php
/*
search.php
 ├─ explicit require_once for needed files in ./functions/common
 ├─ includeDirectory("./functions/search")
 ├─ parses $_GET: the first parameter whose name is a search model (searchmodels.searchmodel_id) selects the model, its value is the search term; unset($_GET)
 ├─ searchLoadConfig()                       [search] → search models from the configuration cache (see below); builds it if missing
 ├─ unknown model → 400 + JSON error (no fallback model)
 ├─ for each search table in the model (in model order), depending on the search table's ttl and the result cache age:
 │    ├─ live search  → searchLiveRows()     [search] → searchSql() against the search table's database (databases.connectionstring)
 │    └─ result cache → searchCachedRows()   [search] → reads the search table's cache file, scores and sorts matches
 ├─ searchTrimToLimit()                      [search] → proportional trimming to the model's limit
 ├─ writes the JSON response + headers X-Search-Source / X-Search-Cache-Age-Seconds
 └─ after the response (searchAfterResponse):
      ├─ searchRebuildCaches()               [search] → rebuilds stale/missing result caches (one build at a time, flock)
      └─ searchConfigRefresh()               [common] → rebuilds a stale configuration cache (manage.php marks it stale on changes)

The configuration cache (functions/common/searchConfig*.php) resides in sys_get_temp_dir()/origo-cache/ and is built from the database tables
searchmodels, searchtables, and databases. The old cache is used until a new one is completely written (atomic swap). Called via
www/search/search-loader.php.
*/

require_once("./functions/includeDirectory.php");
require_once("./functions/common/allFromTable.php");
require_once("./functions/common/arrayColumnSearch.php");
require_once("./functions/common/cacheLock.php");
require_once("./functions/common/cacheStorageDir.php");
require_once("./functions/common/cacheUnlock.php");
require_once("./functions/common/cacheWriteFile.php");
require_once("./functions/common/configTableNames.php");
require_once("./functions/common/configValue.php");
require_once("./functions/common/dbh.php");
require_once("./functions/common/pgArrayToPhp.php");
require_once("./functions/common/pkColumnOfTable.php");
require_once("./functions/common/searchConfigFromDb.php");
require_once("./functions/common/searchConfigRead.php");
require_once("./functions/common/searchConfigRefresh.php");
require_once("./functions/common/searchConfigToken.php");
require_once("./functions/common/searchTableConfig.php");
require_once("./functions/common/sqlQueryError.php");
require_once("./functions/common/tableType.php");

includeDirectory("./functions/search");

header('Content-Type: application/json; charset=utf-8');

$params = $_GET;
unset($_GET);

$configCache = searchLoadConfig();
$selected = searchSelectModel($configCache['config'], $params);
if ($selected === null) {
    http_response_code(400);
    echo json_encode(array('error' => 'Unknown search model'));
    exit;
}
list($model, $query) = $selected;

$allResults = array();
$connections = array();
$needsRefresh = false;
$usedLive = false;
$usedCache = false;
$minCacheAge = null;
foreach ($model['tables'] as $tableConfig) {
    $cacheStatus = searchShouldRefreshCache($tableConfig['tableKey'], $tableConfig['ttl'], $tableConfig['maxCacheAgeFactor']);
    if ($tableConfig['ttl'] === 0 || $cacheStatus === 2) {
        $usedLive = true;
        if ($cacheStatus === 2) {
            @unlink(searchCacheFile($tableConfig['tableKey']));
        }
        $rows = searchLiveRows($tableConfig, $query, $connections);
    } else {
        $usedCache = true;
        $rows = searchCachedRows($tableConfig, $query, $needsRefresh);
        $age = searchCacheAge($tableConfig['tableKey']);
        if ($age !== null && ($minCacheAge === null || $age < $minCacheAge)) {
            $minCacheAge = $age;
        }
    }
    if ($rows !== null) {
        $allResults = array_merge($allResults, $rows);
    }
    if ($cacheStatus > 0) {
        $needsRefresh = true;
    }
}
$allResults = searchTrimToLimit($allResults, $model['limit']);

foreach ($connections as $connection) {
    if ($connection instanceof \PgSql\Connection) {
        pg_close($connection);
    }
}

$source = 'none';
if ($usedLive && $usedCache) {
    $source = 'mixed';
} elseif ($usedLive) {
    $source = 'live';
} elseif ($usedCache) {
    $source = 'cache';
}
header('X-Search-Source: ' . $source);
header('X-Search-Cache-Age-Seconds: ' . ($minCacheAge ?? 'null'));

echo json_encode($allResults);

if ($needsRefresh || $configCache['stale']) {
    $tableConfigs = $model['tables'];
    $configStale = $configCache['stale'];
    searchAfterResponse(function () use ($needsRefresh, $tableConfigs, $configStale) {
        // The configuration refresh goes last: dbh() ends the script if the configuration database is unavailable
        if ($needsRefresh) {
            searchRebuildCaches($tableConfigs);
        }
        if ($configStale) {
            searchConfigRefresh(null, 0, true);
        }
    });
}
