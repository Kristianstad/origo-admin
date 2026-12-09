<?php
/*
manage.php
On ID rename, references, selected row, and history follow to the new ID.
 ├─ includeDirectory("./functions/common")
 ├─ includeDirectory("./functions/manage")
 ├─ $post = array_filter($_POST, ...)      → keeps all update fields and "0", filters other empty values
 ├─ $view = $_GET['view']                  → controls which view/tab is displayed
 ├─ unset($_POST, $_GET)                   → precaution pattern used elsewhere
 │
 ├─ PHASE 1: PARSE INCOMING POST DATA
 │    ├─ builds $groupIdsArray and $infogroupIdsArray from posted id fields
 │    ├─ idPosts($post)            [manage] → all *Id fields (which row is selected in each column)
 │    ├─ sizePosts($post)          [manage] → saved textarea dimensions (UI state)
 │    ├─ categoryPosts($post)      [manage] → which keyword category is selected per field
 │    ├─ focusTable($idPosts)      [manage] → which table is "in focus"
 │    ├─ dbh(), configTables($dbh) [common] → allowed object tables in memory
 │    ├─ viewKeywordCategorized($view)  [manage] → which tables are categorized by keywords in this view
 │    └─ builds $categoriesByTable[<table>] for each categorized table
 │
 ├─ PHASE 2: HANDLE FORM SUBMISSION (if a button was clicked)
 │    ├─ postButton($post)              [manage] → which button was clicked (reveals $type + $command)
 │    ├─ dispatchManageCommand()        [manage] → routes to command handler (create/copy/update/
 │    │                                            delete/operation/undo/redo/restore) with uniform result
 │    └─ executeManageTransaction()     [manage] → runs BEGIN/COMMIT/ROLLBACK, clear database error via
 │                                                 buildErrorAlertJs(), reloads $configTables,
 │                                                 updates cache (search/restricted), marks
 │                                                 affected maps, and logs history
 │
 ├─ PHASE 3: RENDER PAGE SHELL
 │    └─ printManagePageStart()         [manage] → <head>, JS (incl. printKeywordCategoryScripts()),
 │                                                 skin + CSS, top buttons, printViewSwitcher(),
 │                                                 iframes, printHeadForms(), and optional error alert
 │
 └─ PHASE 4: RENDER SELECTED OBJECTS AND END PAGE
      ├─ renderSelectedMap()            [manage] → selected map + child selectors
      ├─ renderSelectedDatabase()       [manage] → selected database + schemas
      ├─ renderSelectedSchema()         [manage] → selected schema + tables (metadataSelectables())
      ├─ renderSelectedClasse()         [manage] → selected class + child selectors
      ├─ renderSelectedInfogroups()     [manage] → nested info groups + child selectors
      ├─ renderSelectedGroups()         [manage] → nested layer groups + child selectors
      ├─ renderSelectedChild()          [manage] → other selected child object (layer/source/table/
      │                                            searchtable/control/plugin etc.)
      └─ printManagePageEnd()           [manage] → JS bootstrap (incl. initResizeImages()) and </body></html>
*/

// Tell browsers to not cache response
header("Cache-Control: must-revalidate, max-age=0, s-maxage=0, no-cache, no-store");

// Expose specific functions
require_once("./functions/includeDirectory.php");

// Expose all functions in given folders
includeDirectory("./functions/common");
includeDirectory("./functions/manage");

// Expose posted data as $post (array)
$post = array_filter($_POST, function ($value, $key) {
    return (str_starts_with($key, 'update') || !empty($value) || $value === "0");
}, ARRAY_FILTER_USE_BOTH);

// Expose view query parameter as $view (string)
$view = null;
if (isset($_GET['view'])) {
    $view = $_GET['view'];
}

// Unset request variables that are no longer needed
unset($_POST, $_GET);

// Create $groupIdsArray (array) from $post and update related, missing $post values
if (isset($post['groupIds'])) {
    $groupIdsArray = explode(',', $post['groupIds']);
    if (!isset($post['groupId'])) {
        $post['groupId'] = $groupIdsArray[0];
    }
} elseif (isset($post['groupId'])) {
    $post['groupIds'] = $post['groupId'];
    $groupIdsArray = array($post['groupId']);
} else {
    $groupIdsArray = array();
}

if (isset($post['infogroupIds'])) {
    $infogroupIdsArray = explode(',', $post['infogroupIds']);
    if (!isset($post['infogroupId'])) {
        $post['infogroupId'] = $infogroupIdsArray[0];
    }
} elseif (isset($post['infogroupId'])) {
    $post['infogroupIds'] = $post['infogroupId'];
    $infogroupIdsArray = array($post['infogroupId']);
} else {
    $infogroupIdsArray = array();
}

// Expose all $post values where the key ends with 'Id' (excluding 'fromMapId', 'toMapId', 'fromGroupId', 'toGroupId') as $idPosts (array)
$idPosts = idPosts($post);

// Expose posted textarea widths, heights and scroll as $sizePosts (array)
$sizePosts = sizePosts($post);

// Expose all $post values where the key ends with 'Category' as $categoryPosts (array)
$categoryPosts = categoryPosts($post);

// Determine which table has focus and expose the id as $focusTable (string)
$focusTable = focusTable($idPosts);

// Expose postgresql database handle as $dbh (handle)
$dbh = dbh();

// Read configuration tables from database and expose as $configTables (array)
$configTables = configTables($dbh);

// Ids of tables (in current view) that should be categorized by keywords, exposed as $keywordCategorized (array)
$keywordCategorized = viewKeywordCategorized($view);

// Configs (from tables) that should be categorized by keywords, exposed as $categoryConfigs (array)
$categoryConfigs = array_intersect_key($configTables, array_flip($keywordCategorized));

// Extract the categories (keywords) for all $categoryConfigs and expose as $categoriesByTable[<table>] (array)
$categoriesByTable = array();
foreach ($categoryConfigs as $table => $config) {
    $catParam = pkColumnOfTable($table);
    $categoriesByTable[$table] = categories($config, $catParam);
}

// If a form has been submitted, validate CSRF token for write commands, dispatch command and execute database changes
$csrfToken = generateCsrfToken();
$errorAlert = '';
$failedUpdate = null;
$postButton = postButton($post);
$writeCommands = array('create', 'copy', 'update', 'delete', 'operation', 'undo', 'redo', 'restore');
if (isset($postButton)) {
    $command = (string) ($post[$postButton] ?? '');
    if (in_array($command, $writeCommands, true) && !validateCsrfToken(isset($post['csrf_token']) ? (string) $post['csrf_token'] : null)) {
        http_response_code(400);
        $errorAlert = buildErrorAlertJs('Ogiltig eller saknad säkerhetstoken. Ladda om sidan och försök igen.');
    } else {
        $commandResult = dispatchManageCommand($dbh, $postButton, $post, $configTables);
        $transactionResult = executeManageTransaction(
            $dbh,
            $commandResult,
            $post,
            $idPosts,
            $groupIdsArray,
            $infogroupIdsArray,
            $configTables,
            $keywordCategorized,
            $categoriesByTable
        );
        $errorAlert = $transactionResult['errorAlert'];
        $failedUpdate = $transactionResult['failedUpdate'];
        unset($commandResult, $transactionResult);
    }
}
session_write_close();
pg_close($dbh);

// Some common information needs to be passed on every time a form is posted, this info is aggregated in $inheritPosts (array)
// $inheritPosts is set to include $idPosts, $sizePosts, $post['groupIds'], $categoryPosts and csrf_token
$inheritPosts = array_merge($idPosts, $sizePosts);
$inheritPosts['csrf_token'] = $csrfToken;
$inheritPosts['_viewDepth'] = 0;
$inheritPosts['_formChanged'] = false;
if (isset($post['groupIds'])) {
    $inheritPosts['groupIds'] = $post['groupIds'];
}
if (isset($post['infogroupIds'])) {
    $inheritPosts['infogroupIds'] = $post['infogroupIds'];
}
foreach ($categoryPosts as $postName => $category) {
    $inheritPosts[$postName] = $category;
}

$currentSkin = currentSkin($configTables['skins'] ?? array());

printManagePageStart(
    $view,
    $configTables,
    $focusTable,
    $inheritPosts,
    $currentSkin,
    $keywordCategorized,
    $categoriesByTable,
    $categoryPosts,
    $idPosts,
    $errorAlert
);

/*
 *********************************************
 *  DYNAMIC CONTENTS BASED ON SELECTED ITEM  *
 *********************************************
*/
$helps = array_column($configTables['helps'], 'help_id');

if (isset($post['mapId'])) {
    renderSelectedMap((string) $post['mapId'], $configTables, $groupIdsArray, $inheritPosts, $helps, $failedUpdate);
    unset($idPosts['mapId']);
} elseif (isset($post['databaseId'])) {
    renderSelectedDatabase((string) $post['databaseId'], $configTables, $inheritPosts, $helps, $failedUpdate);
    unset($idPosts['databaseId']);
}

if (isset($post['schemaId'])) {
    renderSelectedSchema((string) $post['schemaId'], $configTables, $inheritPosts, $helps, $failedUpdate);
    unset($idPosts['schemaId']);
}

if (isset($post['classeId'])) {
    renderSelectedClasse((string) $post['classeId'], $configTables, $inheritPosts, $helps, $failedUpdate);
    unset($idPosts['classeId']);
}

if (!empty($infogroupIdsArray)) {
    renderSelectedInfogroups($infogroupIdsArray, $configTables, $inheritPosts, $helps, $failedUpdate);
}
unset($infogroupIdsArray, $idPosts['infogroupId']);

if (!empty($groupIdsArray)) {
    renderSelectedGroups($groupIdsArray, $configTables, $inheritPosts, $helps, $failedUpdate);
}
unset($groupIdsArray, $idPosts['groupId']);

if (!empty($idPosts)) {
    renderSelectedChild($idPosts, $configTables, $inheritPosts, $helps, $failedUpdate);
}
unset($helps, $idPosts);

printManagePageEnd();
