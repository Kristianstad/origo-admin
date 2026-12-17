<?php
/*
mapstate.php
 ├─ explicit require_once for needed files in ./functions/common
 ├─ includeDirectory("./functions/mapstate") → loads all 6 function files below
 ├─ sendCorsHeaders()                        [common] – sends CORS headers per constants/allowedOrigins.php
 ├─ dbh()                                    [common] – opens database connection
 ├─ cleanupOldMapStates($dbh, $mapstateMaxUnused)  → runs on EVERY request, regardless of method
 └─ switch on HTTP method:
     ├─ OPTIONS → closes connection, exits (CORS preflight, 403 on disallowed origin)
     ├─ POST    → 403 on disallowed origin, otherwise createMapState($dbh)
     ├─ GET     → retrieveMapState($dbh) → validateMapStateId() → updateLastUse()
     └─ other   → 405 Method Not Allowed
*/

require_once __DIR__ . '/functions/includeDirectory.php';
require_once __DIR__ . '/functions/common/configValue.php';
require_once __DIR__ . '/functions/common/dbh.php';
require_once __DIR__ . '/functions/common/isHostInDomain.php';
require_once __DIR__ . '/functions/common/isOriginAllowed.php';
require_once __DIR__ . '/functions/common/sendCorsHeaders.php';
includeDirectory(__DIR__ . '/functions/mapstate');

$mapstateMaxUnused = configValue('mapstateMaxUnused');

$dbh = dbh();

header('Content-Type: application/json; charset=utf-8');
$originAllowed = sendCorsHeaders('GET, POST, OPTIONS', 'Content-Type');
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, s-maxage=0');
header('Pragma: no-cache');
header('Expires: 0');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    pg_close($dbh);
    if (!$originAllowed) {
        http_response_code(403);
    }
    exit(0);
}

if (!$dbh) {
    http_response_code(500);
    echo json_encode(['error' => 'Databasanslutning saknas']);
    exit;
}

cleanupOldMapStates($dbh, $mapstateMaxUnused);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$originAllowed) {
        pg_close($dbh);
        http_response_code(403);
        echo json_encode(['error' => 'Ursprung ej tillåtet']);
        exit;
    }
    createMapState($dbh);
    pg_close($dbh);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    retrieveMapState($dbh);
    pg_close($dbh);
    exit;
}

pg_close($dbh);
http_response_code(405);
echo json_encode(['error' => 'Metod ej tillåten']);
