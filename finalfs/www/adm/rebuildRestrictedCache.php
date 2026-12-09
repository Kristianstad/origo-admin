<?php
/*
rebuildRestrictedCache.php
 ├─ includeDirectory("./functions/common")
 ├─ restrictedCacheRefresh()              [common] → builds the restricted cache atomically from current configuration
 └─ responds with result in hiddenFrame; on error the previous cache is left untouched
*/

header("Cache-Control: must-revalidate, max-age=0, s-maxage=0, no-cache, no-store");

require_once("./functions/includeDirectory.php");
includeDirectory("./functions/common");

$message = restrictedCacheRefresh()
    ? 'Restricted-cachen har byggts om.'
    : 'Restricted-cachen kunde inte byggas om. En tidigare cache används om den finns.';
echo '<script>alert(' . jsonForInlineJs($message) . ');</script>';
