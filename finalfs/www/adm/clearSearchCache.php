<?php
/*
clearSearchCache.php
 ├─ includeDirectory("./functions/common")
 ├─ searchClearResultCaches()                [common] → removes all search table result caches
 ├─ searchConfigMarkStale()                  [common] → marks the configuration cache as stale
 ├─ searchConfigRefresh(null, 5)             [common] → rebuilds it from the database (waits at most 5 s for an in-progress build)
 └─ responds with an alert in hiddenFrame; if the build fails, the old cache continues to be used
*/

header("Cache-Control: must-revalidate, max-age=0, s-maxage=0, no-cache, no-store");

require_once("./functions/includeDirectory.php");
includeDirectory("./functions/common");

searchClearResultCaches();
searchConfigMarkStale();
$message = searchConfigRefresh(null, 5)
    ? 'Sökcachen har tömts och sökkonfigurationen har uppdaterats.'
    : 'Sökcachen har tömts. Sökkonfigurationen kunde inte uppdateras just nu; den gamla konfigurationscachen används tills en ny har byggts.';
echo '<script>alert(' . jsonForInlineJs($message) . ');</script>';
