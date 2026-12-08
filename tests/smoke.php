<?php
// Smoke-test mot PostgreSQL för JSON-import (read_json.php) och CRUD + historik (manage.php).
// Förutsätter att databasen initierats med finalfs/initdb/050.postgres.sql och 060.origo.sql.
//
// Körning:
//   php tests/smoke.php
//
// Valfria miljövariabler:
//   SMOKE_DB_DSN    Anslutningssträng till PostgreSQL (standard: finalfs/www/adm/constants/dbhConnectionString.php)
//   SMOKE_BASE_URL  Befintlig bas-URL till /adm (annars startas PHP:s inbyggda server automatiskt)

if (!extension_loaded('pgsql')) {
    fwrite(STDERR, "FEL: PHP-tillägget pgsql krävs för att köra smoke-testet.\n");
    exit(1);
}

$repoRoot = dirname(__DIR__);
$admDir = $repoRoot . '/finalfs/www/adm';
$schema = 'map_configs';

$dsn = getenv('SMOKE_DB_DSN');
if ($dsn === false || $dsn === '') {
    $dbhConnectionString = '';
    require $admDir . '/constants/dbhConnectionString.php';
    $dsn = $dbhConnectionString;
}

$dbh = @pg_connect($dsn);
if ($dbh === false) {
    fwrite(STDERR, "FEL: Kunde inte ansluta till PostgreSQL.\n");
    exit(1);
}

$serverProc = null;
$serverStderr = null;
$baseUrl = getenv('SMOKE_BASE_URL');
if ($baseUrl === false || $baseUrl === '') {
    $port = findFreePort();
    $baseUrl = "http://127.0.0.1:{$port}";
    $cmd = array(PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $admDir);
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $serverProc = proc_open($cmd, $descriptors, $pipes, $admDir);
    if (!is_resource($serverProc)) {
        fwrite(STDERR, "FEL: Kunde inte starta PHP:s inbyggda webbserver.\n");
        exit(1);
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $serverStderr = $pipes[2];

    register_shutdown_function(function () use ($serverProc, $pipes) {
        if (is_resource($pipes[1])) {
            fclose($pipes[1]);
        }
        if (is_resource($pipes[2])) {
            fclose($pipes[2]);
        }
        if (is_resource($serverProc)) {
            proc_terminate($serverProc);
            proc_close($serverProc);
        }
    });

    if (!waitForServer('127.0.0.1', $port, 10.0)) {
        $errOut = is_resource($serverStderr) ? stream_get_contents($serverStderr) : '';
        fwrite(STDERR, "FEL: PHP-servern svarade inte på {$baseUrl}.\n{$errOut}\n");
        exit(1);
    }
}
$baseUrl = rtrim($baseUrl, '/');

$passed = 0;

function findFreePort(): int
{
    $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        fwrite(STDERR, "FEL: Kunde inte allokera en ledig TCP-port: {$errstr}\n");
        exit(1);
    }
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    $parts = explode(':', (string) $name);
    return (int) end($parts);
}

function waitForServer(string $host, int $port, float $timeoutSeconds): bool
{
    $deadline = microtime(true) + $timeoutSeconds;
    while (microtime(true) < $deadline) {
        $conn = @fsockopen($host, $port, $errno, $errstr, 0.2);
        if (is_resource($conn)) {
            fclose($conn);
            return true;
        }
        usleep(100000);
    }
    return false;
}

/**
 * @param array<string, string> $postData
 * @return array{status: int, headers: array<int, string>, body: string, cookies: array<string, string>}
 */
function httpRequest(string $url, string $method = 'GET', array $postData = array(), array $cookies = array()): array
{
    $headerLines = array();
    if (!empty($cookies)) {
        $cookiePairs = array();
        foreach ($cookies as $name => $value) {
            $cookiePairs[] = "{$name}={$value}";
        }
        $headerLines[] = 'Cookie: ' . implode('; ', $cookiePairs);
    }

    $httpOptions = array(
        'method' => $method,
        'ignore_errors' => true,
        'timeout' => 15,
    );

    if ($method === 'POST') {
        $headerLines[] = 'Content-Type: application/x-www-form-urlencoded';
        $httpOptions['content'] = http_build_query($postData, '', '&', PHP_QUERY_RFC3986);
    }

    if (!empty($headerLines)) {
        $httpOptions['header'] = implode("\r\n", $headerLines);
    }

    $context = stream_context_create(array('http' => $httpOptions));
    $body = @file_get_contents($url, false, $context);
    $responseHeaders = function_exists('http_get_last_response_headers')
        ? (http_get_last_response_headers() ?? array())
        : array();

    $status = 0;
    if (isset($responseHeaders[0]) && preg_match('/\s(\d{3})\b/', $responseHeaders[0], $match)) {
        $status = (int) $match[1];
    }

    $parsedCookies = $cookies;
    foreach ($responseHeaders as $line) {
        if (stripos($line, 'Set-Cookie:') === 0) {
            $cookiePart = trim(substr($line, strlen('Set-Cookie:')));
            $pair = explode(';', $cookiePart, 2)[0];
            $eqPos = strpos($pair, '=');
            if ($eqPos !== false) {
                $name = trim(substr($pair, 0, $eqPos));
                $value = trim(substr($pair, $eqPos + 1));
                $parsedCookies[$name] = $value;
            }
        }
    }

    return array(
        'status' => $status,
        'headers' => $responseHeaders,
        'body' => $body === false ? '' : $body,
        'cookies' => $parsedCookies,
    );
}

function assertTrue(bool $condition, string $message, string $details = ''): void
{
    global $passed, $serverStderr;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        if ($details !== '') {
            fwrite(STDERR, "  Detaljer: {$details}\n");
        }
        if (is_resource($serverStderr)) {
            $errOut = trim((string) stream_get_contents($serverStderr));
            if ($errOut !== '') {
                fwrite(STDERR, "  PHP-server stderr:\n{$errOut}\n");
            }
        }
        exit(1);
    }
    $passed++;
    echo "PASS: {$message}\n";
}

function assertNoPhpFatal(string $body, string $context): void
{
    $badPatterns = array('Fatal error:', 'Parse error:', 'Uncaught ');
    foreach ($badPatterns as $pattern) {
        assertTrue(
            strpos($body, $pattern) === false,
            "{$context}: inget PHP-fel ({$pattern}) i svaret"
        );
    }
}

/**
 * @param array<int, mixed> $params
 * @return array<string, mixed>|null
 */
function fetchRow($dbh, string $sql, array $params = array()): ?array
{
    $res = empty($params) ? pg_query($dbh, $sql) : pg_query_params($dbh, $sql, $params);
    if ($res === false) {
        fwrite(STDERR, "FAIL: SQL-fel: " . pg_last_error($dbh) . "\n");
        exit(1);
    }
    $row = pg_fetch_assoc($res);
    return is_array($row) ? $row : null;
}

// 1. Verifiera initdb-grunddata
$demoMap = fetchRow($dbh, "SELECT map_id FROM {$schema}.maps WHERE map_id = $1", array('demokarta'));
assertTrue($demoMap !== null, 'initdb: demokarta finns i map_configs.maps');

// 2. Import via read_json.php (GET + CSRF + POST)
$readJsonGet = httpRequest("{$baseUrl}/read_json.php");
assertTrue(
    $readJsonGet['status'] === 200,
    'read_json GET returnerar 200',
    "status={$readJsonGet['status']} body=" . substr(trim($readJsonGet['body']), 0, 300)
);
assertNoPhpFatal($readJsonGet['body'], 'read_json GET');

$csrfMatch = array();
assertTrue(
    preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/i', $readJsonGet['body'], $csrfMatch) === 1,
    'read_json GET innehåller csrf_token'
);
$csrfToken = $csrfMatch[1];
$cookies = $readJsonGet['cookies'];
assertTrue(!empty($cookies), 'read_json GET sätter sessionscookie');

$demoJsonPath = $repoRoot . '/finalfs/www/demokarta/index.json';
$demoJson = file_get_contents($demoJsonPath);
assertTrue(is_string($demoJson) && $demoJson !== '', 'demokarta/index.json kunde läsas');

$importId = 'smoke_' . substr(bin2hex(random_bytes(4)), 0, 8);
$importedMapId = 'smoke_map#' . $importId;

$badCsrf = httpRequest("{$baseUrl}/read_json.php", 'POST', array(
    'csrf_token' => 'ogiltig_token',
    'json' => $demoJson,
    'importid' => $importId,
    'mapid' => $importedMapId,
    'map' => 'yes',
    'submit' => 'submit',
), $cookies);
assertTrue($badCsrf['status'] === 400, 'read_json POST avvisar ogiltig CSRF-token med 400');

$importPost = httpRequest("{$baseUrl}/read_json.php", 'POST', array(
    'csrf_token' => $csrfToken,
    'json' => $demoJson,
    'importid' => $importId,
    'mapid' => $importedMapId,
    'layers' => 'yes',
    'groups' => 'yes',
    'map' => 'yes',
    'controls' => 'yes',
    'footers' => 'yes',
    'proj4defs' => 'yes',
    'sources' => 'yes',
    'tilegrids' => 'yes',
    'styles' => 'yes',
    'services' => 'yes',
    'submit' => 'submit',
), $cookies);
assertTrue($importPost['status'] === 200, 'read_json POST returnerar 200');
assertNoPhpFatal($importPost['body'], 'read_json POST');
assertTrue(
    strpos($importPost['body'], 'Import lyckades!') !== false,
    'read_json POST rapporterar lyckad import'
);

$importedMap = fetchRow($dbh, "SELECT map_id, controls, groups FROM {$schema}.maps WHERE map_id = $1", array($importedMapId));
assertTrue($importedMap !== null, "read_json: importerad karta ({$importedMapId}) finns i DB");

// 3. manage.php GET + CSRF
$manageGet = httpRequest("{$baseUrl}/manage.php");
assertTrue($manageGet['status'] === 200, 'manage.php GET returnerar 200');
assertNoPhpFatal($manageGet['body'], 'manage.php GET');
assertTrue(
    strpos($manageGet['body'], 'Administrationsverktyg för Origo') !== false,
    'manage.php GET renderar sidtitel'
);

$manageCsrfMatch = array();
assertTrue(
    preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/i', $manageGet['body'], $manageCsrfMatch) === 1,
    'manage.php GET innehåller csrf_token'
);
$manageCsrfToken = $manageCsrfMatch[1];
$manageCookies = $manageGet['cookies'];
assertTrue(!empty($manageCookies), 'manage.php GET sätter sessionscookie');

// 4. CRUD i manage.php: create group (inkl. negativt CSRF-test)
$groupId = 'smoke_group#' . $importId;
$copyGroupId = $groupId . '-kopia';
$targetKey = 'group:' . $groupId;

$badManageCsrf = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => 'ogiltig_token',
    'groupIdNew' => $groupId,
    'groupButton' => 'create',
), $manageCookies);
assertTrue($badManageCsrf['status'] === 400, 'manage create avvisar ogiltig CSRF-token med 400');
assertNoPhpFatal($badManageCsrf['body'], 'manage create ogiltig CSRF');
assertTrue(
    strpos($badManageCsrf['body'], 'Ogiltig eller saknad säkerhetstoken') !== false
        || strpos($badManageCsrf['body'], 'Ogiltig eller saknad s\\u00e4kerhetstoken') !== false,
    'manage create visar CSRF-felmeddelande'
);
$groupAfterBadCsrf = fetchRow($dbh, "SELECT group_id FROM {$schema}.groups WHERE group_id = $1", array($groupId));
assertTrue($groupAfterBadCsrf === null, 'manage create: ingen grupp skapades vid ogiltig CSRF-token');

$createResp = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'groupIdNew' => $groupId,
    'groupButton' => 'create',
), $manageCookies);
assertTrue($createResp['status'] === 200, 'manage create returnerar 200');
assertNoPhpFatal($createResp['body'], 'manage create');
assertTrue(
    strpos($createResp['body'], 'Kunde inte ') === false && strpos($createResp['body'], 'Databasfel:') === false,
    'manage create ger inget databasfel'
);

$groupRow = fetchRow($dbh, "SELECT group_id, title FROM {$schema}.groups WHERE group_id = $1", array($groupId));
assertTrue($groupRow !== null, "manage create: gruppen {$groupId} skapades i DB");

$createEdit = fetchRow(
    $dbh,
    "SELECT edit_id, action FROM {$schema}.edits WHERE target_key = $1 ORDER BY edit_id DESC LIMIT 1",
    array($targetKey)
);
assertTrue($createEdit !== null && $createEdit['action'] === 'create', 'manage create: historikpost (create) loggades');

// 5. Update 1 & Update 2
$update1 = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'groupId' => $groupId,
    'groupButton' => 'update',
    'updateGroup_id' => $groupId,
    'updateTitle' => 'Smoke Titel 1',
    'updateExpanded' => 'f',
    'updateAbstract' => "Rad 1\nRad 2",
), $manageCookies);
assertTrue($update1['status'] === 200, 'manage update 1 returnerar 200');
assertNoPhpFatal($update1['body'], 'manage update 1');

$groupRow = fetchRow($dbh, "SELECT title, abstract FROM {$schema}.groups WHERE group_id = $1", array($groupId));
assertTrue(
    $groupRow !== null && $groupRow['title'] === 'Smoke Titel 1' && $groupRow['abstract'] === 'Rad 1<br>Rad 2',
    'manage update 1: title och radbruten abstract sparades i DB'
);

$update2 = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'groupId' => $groupId,
    'groupButton' => 'update',
    'updateGroup_id' => $groupId,
    'updateTitle' => 'Smoke Titel 2',
    'updateExpanded' => 't',
    'updateAbstract' => 'Uppdaterad text',
), $manageCookies);
assertTrue($update2['status'] === 200, 'manage update 2 returnerar 200');
assertNoPhpFatal($update2['body'], 'manage update 2');

$groupRow = fetchRow($dbh, "SELECT title, expanded, abstract FROM {$schema}.groups WHERE group_id = $1", array($groupId));
assertTrue(
    $groupRow !== null && $groupRow['title'] === 'Smoke Titel 2' && $groupRow['expanded'] === 't',
    'manage update 2: nya värden sparades i DB'
);

// 6. Ångra (undo) och Gör om (redo)
$undoResp = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'groupId' => $groupId,
    'groupButton' => 'undo',
    'target_key' => $targetKey,
    'target_table' => 'groups',
    'target_id' => $groupId,
), $manageCookies);
assertTrue($undoResp['status'] === 200, 'manage undo returnerar 200');
assertNoPhpFatal($undoResp['body'], 'manage undo');

$groupRow = fetchRow($dbh, "SELECT title, expanded, abstract FROM {$schema}.groups WHERE group_id = $1", array($groupId));
assertTrue(
    $groupRow !== null && $groupRow['title'] === 'Smoke Titel 1' && $groupRow['expanded'] === 'f' && $groupRow['abstract'] === 'Rad 1<br>Rad 2',
    'manage undo: återställde tillståndet från update 1'
);

$redoResp = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'groupId' => $groupId,
    'groupButton' => 'redo',
    'target_key' => $targetKey,
    'target_table' => 'groups',
    'target_id' => $groupId,
), $manageCookies);
assertTrue($redoResp['status'] === 200, 'manage redo returnerar 200');
assertNoPhpFatal($redoResp['body'], 'manage redo');

$groupRow = fetchRow($dbh, "SELECT title, expanded, abstract FROM {$schema}.groups WHERE group_id = $1", array($groupId));
assertTrue(
    $groupRow !== null && $groupRow['title'] === 'Smoke Titel 2' && $groupRow['expanded'] === 't' && $groupRow['abstract'] === 'Uppdaterad text',
    'manage redo: återinförde tillståndet från update 2'
);

// 7. Kopiera (copy)
$copyResp = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'groupId' => $groupId,
    'groupButton' => 'copy',
    'updateGroup_id' => $groupId,
    'updateTitle' => 'Smoke Kopia',
    'updateExpanded' => 'f',
), $manageCookies);
assertTrue($copyResp['status'] === 200, 'manage copy returnerar 200');
assertNoPhpFatal($copyResp['body'], 'manage copy');

$copyRow = fetchRow($dbh, "SELECT group_id, title FROM {$schema}.groups WHERE group_id = $1", array($copyGroupId));
assertTrue($copyRow !== null && $copyRow['title'] === 'Smoke Kopia', "manage copy: kopian {$copyGroupId} skapades i DB");

// 8. Operation: koppla gruppen till importerad karta och koppla bort igen
$addOpResp = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'groupId' => $groupId,
    'groupButton' => 'operation',
    'toMapId' => $importedMapId,
), $manageCookies);
assertTrue($addOpResp['status'] === 200, 'manage operation add returnerar 200');
assertNoPhpFatal($addOpResp['body'], 'manage operation add');

$mapAfterAdd = fetchRow(
    $dbh,
    "SELECT changed, ($2 = ANY(groups)) AS has_group FROM {$schema}.maps WHERE map_id = $1",
    array($importedMapId, $groupId)
);
assertTrue(
    $mapAfterAdd !== null && $mapAfterAdd['has_group'] === 't' && $mapAfterAdd['changed'] === 't',
    'manage operation add: gruppen lades till i kartan och kartan markerades som ändrad'
);

$removeOpResp = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'groupId' => $groupId,
    'groupButton' => 'operation',
    'fromMapId' => $importedMapId,
), $manageCookies);
assertTrue($removeOpResp['status'] === 200, 'manage operation remove returnerar 200');
assertNoPhpFatal($removeOpResp['body'], 'manage operation remove');

$mapAfterRemove = fetchRow(
    $dbh,
    "SELECT ($2 = ANY(COALESCE(groups, '{}'::varchar[]))) AS has_group FROM {$schema}.maps WHERE map_id = $1",
    array($importedMapId, $groupId)
);
assertTrue(
    $mapAfterRemove !== null && $mapAfterRemove['has_group'] === 'f',
    'manage operation remove: gruppen togs bort från kartan'
);

// 9. Radera (delete) och återställ (restore)
$deleteResp = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'groupId' => $groupId,
    'groupIdDel' => $groupId,
    'groupButton' => 'delete',
), $manageCookies);
assertTrue($deleteResp['status'] === 200, 'manage delete returnerar 200');
assertNoPhpFatal($deleteResp['body'], 'manage delete');

$deletedGroup = fetchRow($dbh, "SELECT group_id FROM {$schema}.groups WHERE group_id = $1", array($groupId));
assertTrue($deletedGroup === null, 'manage delete: gruppen raderades ur DB');

$deleteEdit = fetchRow(
    $dbh,
    "SELECT edit_id, action FROM {$schema}.edits WHERE target_key = $1 ORDER BY edit_id DESC LIMIT 1",
    array($targetKey)
);
assertTrue($deleteEdit !== null && $deleteEdit['action'] === 'delete', 'manage delete: historikpost (delete) loggades');

$restoreResp = httpRequest("{$baseUrl}/manage.php", 'POST', array(
    'csrf_token' => $manageCsrfToken,
    'editButton' => 'restore',
    'restoreEditId' => (string) $deleteEdit['edit_id'],
), $manageCookies);
assertTrue($restoreResp['status'] === 200, 'manage restore returnerar 200');
assertNoPhpFatal($restoreResp['body'], 'manage restore');

$restoredGroup = fetchRow($dbh, "SELECT title, expanded FROM {$schema}.groups WHERE group_id = $1", array($groupId));
assertTrue(
    $restoredGroup !== null && $restoredGroup['title'] === 'Smoke Titel 2' && $restoredGroup['expanded'] === 't',
    'manage restore: raderad grupp återställdes i DB'
);

pg_close($dbh);
echo "\nAlla {$passed} smoke-kontroller passerade.\n";
