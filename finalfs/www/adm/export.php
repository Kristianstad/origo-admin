<?php
/*
export.php
 ├─ includeDirectory("./functions/common")
 ├─ includeDirectory("./functions/export")
 ├─ readAndCloseSession(), dbh(), initUserLdap()   [common]
 ├─ not logged in, missing FME token, or invalid hostname → exitWithExportMessage()
 ├─ printExportPage() → "you will receive an email"; fastcgi_finish_request() normally sends the response (not when debugging)
 └─ runExportJob()                                 [export] → the rest of the export, after the response is sent:
      ├─ exportRequest()           → validates parameters and calculates bounding box, width, and height
      ├─ allFromTable(), allLayerIds()  → the layers in the map
      ├─ createExportJob(), registerExportCleanup()  → temporary directory cleaned up when the script exits
      ├─ writeExportDrawings()     → drawn layers from the request body
      ├─ exportLayerRequests(), exportTargets(), fetchExportData()
      │                            → fetches data from the map service (WMS/WFS) according to the format
      ├─ exportFmeParameters()     → parameters for the FME workflow according to the format
      └─ submitFmeJob()            → FME Flow converts and emails the result to the user

Settings: constants/exportConfig.php (servers, directories, FME), constants/exportFormats.php
(what each export format does), constants/fmeToken.php (secret token), and constants/trustedDomain.php.
*/

// Tell browsers to not cache response
header("Cache-Control: must-revalidate, max-age=0, s-maxage=0, no-cache, no-store");

// Expose specific functions
require_once("./functions/includeDirectory.php");

// Expose all functions in given folders
includeDirectory("./functions/common");
includeDirectory("./functions/export");

readAndCloseSession();

$dbh = dbh();
$authMethod = configValue('authMethod');

if ($authMethod === 'ldap') {
    initUserLdap($dbh);
}

if (empty($_SESSION['user'])) {
    exitWithExportMessage($dbh, 200, '<b style="color:#ff0000">Ej inloggad!</b>');
}

$fmeToken = configValue('fmeToken');
if ($fmeToken === '' || $fmeToken === 'REPLACE_WITH_FME_FLOW_TOKEN') {
    error_log('FME token constant is empty.');
    exitWithExportMessage($dbh, 503, '<b>Exporttjänsten är inte konfigurerad.</b>');
}

$exportBaseUrl = exportBaseUrl();
if ($exportBaseUrl === '') {
    error_log('Export host rejected: '.($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '-'));
    exitWithExportMessage($dbh, 400, '<b>Ogiltigt värdnamn.</b>');
}

// Set to true to keep the temporary files and send the response when the script ends, so that the PHP log can be read
$keepTempFilesForDebugging = false;

printExportPage('Du får ett epostmeddelande när exporten är färdig.');

if (!$keepTempFilesForDebugging && function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}

runExportJob($dbh, $_SESSION['user'], $_GET, exportRequestBody(), $exportBaseUrl, $fmeToken, $keepTempFilesForDebugging);
