<?php
/*
info.php
 ├─ includeDirectory("./functions/common")
 ├─ includeDirectory("./functions/info")   → loads printParents, printSourceDetails, printAduserDetails, printUniqueLogins, countLoginsSince
 ├─ dbh()                                          [common]
 ├─ validates ?type= against object tables with expected id column (404 if invalid)
 ├─ toSwedish($childType)                          [common] → Swedish translation of the type name
 ├─ allFromTable($dbh, $configSchema, ...)         [common] → fetches rows from validated type
 ├─ arrayColumnSearch(...)                         [common] → finds ONE row based on column value
 ├─ makeBasicTarget()/makeFullTarget()             [common] → builds basic/full target for the object
 ├─ targetTable()/targetIdColumn()                 [common] → reads the target's table and id column
 ├─ targetConfigParam()                            [common] → reads the target's field
 ├─ (if $childType == 'source') printSourceDetails(...)  [info] → reads .qgs file via loadSourceQgsXml()
 ├─ (if $childType == 'aduser') printAduserDetails(...)  [info] → login statistics via printUniqueLogins()
 ├─ findAllParents($dbh, $child)                   [common] → finds all objects referencing this target
 └─ printParents($allParents)                      [info] → outputs linked list of parents
     └─ uses internally: assocArrayValues, toSwedish  [common]
*/

// Tell browsers to not cache response
header("Cache-Control: must-revalidate, max-age=0, s-maxage=0, no-cache, no-store");

// Expose specific functions
require_once("./functions/includeDirectory.php");

// Expose all functions in given folders
includeDirectory("./functions/common");
includeDirectory("./functions/info");

$configSchema = configValue('configSchema');

$dbh = dbh();

$childType   = $_GET['type'] ?? '';
if (!is_string($childType)) {
    http_response_code(404);
    exit('Object type not found');
}
$childId     = $_GET['id'] ?? '';
$childTable = typeTableName($childType);
if (!in_array($childTable, configTableNames($dbh), true)) {
    http_response_code(404);
    exit('Object type not found');
}
$childTypeSv = toSwedish($childType);
$currentSkin = currentSkin(allFromTable($dbh, $configSchema, 'skins'));

// === Start of page ===
echo <<<HTML
<!DOCTYPE html>
<html>
<head>
HTML;
renderUtilityHead($currentSkin, 'info');
echo <<<HTML
</head>
<body>
HTML;

// === Content ===
if (!empty($childId)) {
    echo "<div>";
    echo "<h2>$childId</h2> ($childTypeSv)</br>";

    $child = makeBasicTarget($childType, $childId);
    $childId = targetId($child);
    $allOfChildType = allFromTable($dbh, $configSchema, targetTable($child));
    $childFullTarget = makeFullTarget($childType, arrayColumnSearch($childId, targetIdColumn($child), $allOfChildType));
    if (!empty(targetConfigParam($childFullTarget, 'name'))) {
        echo "<b>Namn: </b>" . targetConfigParam($childFullTarget, 'name') . "</br>";
    }
    if (!empty(targetConfigParam($childFullTarget, 'alias'))) {
        echo "<b>Alias: </b>" . targetConfigParam($childFullTarget, 'alias') . "</br>";
    }
    if (!empty(targetConfigParam($childFullTarget, 'info'))) {
        echo targetConfigParam($childFullTarget, 'info') . "</br>";
    }

    if ($childType === 'source') {
        printSourceDetails($dbh, $configSchema, $childFullTarget, $childId);
    }

    if ($childType === 'aduser') {
        printAduserDetails($allOfChildType);
    }

    $allParents = findAllParents($dbh, $child);
    if (!empty(array_values($allParents))) {
        echo "<h3 style='margin-top:0.5em'>Används av</h3></br>";
        printParents($allParents);
    }

    echo '</div>';

    if (!empty($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'info.php') !== false) {
        echo '&nbsp;<button type="button" title="Tillbaka" aria-label="Tillbaka" onclick="history.back()"><span class="backArrow" aria-hidden="true">&#x2190;</span></button>';
    }

    echo "&nbsp;<form action='manage.php' method='post' target='_blank' style='display:inline'><button type='submit' title='Administrera' aria-label='Administrera' name='" . $childType . "Id' value='" . $childId . "'><span class='adminArrow' aria-hidden='true'>&#x21AA;</span><span class='adminAsterisk' aria-hidden='true'>*</span></button></form>";
    echo "&nbsp;".renderCloseButton();
}

pg_close($dbh);

// === End of page ===
echo <<<HTML
</body>
</html>
HTML;
