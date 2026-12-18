<?php
// PostgreSQL smoke test for JSON import (read_json.php), CRUD + history (manage.php), writeConfig.php, news.php, and mapstate.php.
// Assumes the database was initialized with finalfs/initdb/050.postgres.sql and 060.origo.sql.
//
// Usage:
//   php tests/smoke.php
//
// Optional environment variables:
//   SMOKE_DB_DSN    PostgreSQL connection string (default: finalfs/www/adm/constants/dbhConnectionString.php)
//   SMOKE_BASE_URL  Existing base URL to /adm (otherwise PHP's built-in server is started automatically)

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
$sessionSaveDir = null;
$baseUrl = getenv('SMOKE_BASE_URL');
if ($baseUrl === false || $baseUrl === '') {
    $sessionSaveDir = sys_get_temp_dir() . '/origo_smoke_sess_' . bin2hex(random_bytes(4));
    mkdir($sessionSaveDir, 0700, true);
    $port = findFreePort();
    $baseUrl = "http://127.0.0.1:{$port}";
    $cmd = array(PHP_BINARY, '-d', "session.save_path={$sessionSaveDir}", '-S', "127.0.0.1:{$port}", '-t', $admDir);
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

    register_shutdown_function(function () use ($serverProc, $pipes, $sessionSaveDir) {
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
        if (is_string($sessionSaveDir) && is_dir($sessionSaveDir)) {
            foreach (glob($sessionSaveDir . '/*') ?: array() as $sessionFile) {
                @unlink($sessionFile);
            }
            @rmdir($sessionSaveDir);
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
 * @param array<string, string> $cookies
 * @return array{status: int, headers: array<int, string>, body: string, cookies: array<string, string>}
 */
function httpRequest(
    string $url,
    string $method = 'GET',
    array $postData = array(),
    array $cookies = array(),
    ?string $rawBody = null,
    string $contentType = 'application/x-www-form-urlencoded'
): array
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
        $headerLines[] = "Content-Type: {$contentType}";
        $httpOptions['content'] = $rawBody !== null
            ? $rawBody
            : http_build_query($postData, '', '&', PHP_QUERY_RFC3986);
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

// 1. Verify initdb seed data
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

// 4. CRUD in manage.php: create group (including negative CSRF test)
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

// 6. Undo and Redo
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

// 7. Copy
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

// 8. Operation: attach the group to the imported map and detach it again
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

// 9. Delete and restore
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

// 10. read_json.php: special characters in titles/URLs/abstracts and rollback on database error
$specialImportId = 'spec_' . bin2hex(random_bytes(4));
$specialMapId = 'smoke_spec#' . $specialImportId;
$specialTitle = 'ÅÄÖ "Citat" & \'Enkel\' <tag>';
$specialAbstract = "Rad 1 med 'citat' och \\backslash\\\nRad 2 med & och <b>HTML</b>";
$specialUrl = 'https://kartor.example.com/wms?a=1&b=2&name=%C3%A5%C3%A4%C3%B6';
$specialJson = json_encode(array(
    'projectionCode' => 'EPSG:3857',
    'extent' => array(-20026376.39, -20048966.10, 20026376.39, 20048966.10),
    'center' => array(1770000, 8770000),
    'zoom' => 7,
    'resolutions' => array(156543.03, 78271.52),
    'groups' => array(
        array('name' => 'spec_group', 'title' => $specialTitle, 'abstract' => $specialAbstract, 'expanded' => false),
    ),
    'source' => array(
        'spec_src' => array('url' => $specialUrl),
    ),
    'layers' => array(
        array(
            'name' => 'spec_layer',
            'title' => $specialTitle,
            'abstract' => $specialAbstract,
            'group' => 'spec_group',
            'source' => 'spec_src',
            'type' => 'WMS',
            'format' => 'image/png',
        ),
    ),
), JSON_THROW_ON_ERROR);

$specialResp = httpRequest("{$baseUrl}/read_json.php", 'POST', array(
    'csrf_token' => $csrfToken,
    'json' => $specialJson,
    'importid' => $specialImportId,
    'mapid' => $specialMapId,
    'layers' => 'yes',
    'groups' => 'yes',
    'map' => 'yes',
    'sources' => 'yes',
    'services' => 'yes',
    'submit' => 'submit',
), $cookies);
assertTrue($specialResp['status'] === 200, 'read_json specialtecken returnerar 200');
assertNoPhpFatal($specialResp['body'], 'read_json specialtecken');
assertTrue(strpos($specialResp['body'], 'Import lyckades!') !== false, 'read_json specialtecken rapporterar lyckad import');

$specialGroupRow = fetchRow(
    $dbh,
    "SELECT title, abstract FROM {$schema}.groups WHERE group_id = $1",
    array("spec_group#{$specialImportId}")
);
$expectedSpecialAbstract = str_replace("\n", '<br />', $specialAbstract);
assertTrue(
    $specialGroupRow !== null && $specialGroupRow['title'] === $specialTitle && $specialGroupRow['abstract'] === $expectedSpecialAbstract,
    'read_json specialtecken: grupptitel och beskrivning sparades oförvanskade i DB'
);

$rollbackImportId = 'rb_' . bin2hex(random_bytes(4));
$rollbackGroupId = "rb_group#{$rollbackImportId}";
$rollbackJson = json_encode(array(
    'projectionCode' => 'EPSG:3857',
    'extent' => array(-20026376.39, -20048966.10, 20026376.39, 20048966.10),
    'center' => array(1770000, 8770000),
    'zoom' => 7,
    'resolutions' => array(156543.03, 78271.52),
    'groups' => array(
        array('name' => 'rb_group', 'title' => 'Ska rullas tillbaka', 'expanded' => false),
    ),
), JSON_THROW_ON_ERROR);
$rollbackResp = httpRequest("{$baseUrl}/read_json.php", 'POST', array(
    'csrf_token' => $csrfToken,
    'json' => $rollbackJson,
    'importid' => $rollbackImportId,
    'mapid' => $importedMapId,
    'groups' => 'yes',
    'map' => 'yes',
    'submit' => 'submit',
), $cookies);
assertTrue($rollbackResp['status'] === 400 && strpos($rollbackResp['body'], 'Importen misslyckades') !== false, 'read_json rollback rapporterar fel vid dubblett av map_id');
assertNoPhpFatal($rollbackResp['body'], 'read_json rollback');
$rbGroupRow = fetchRow($dbh, "SELECT group_id FROM {$schema}.groups WHERE group_id = $1", array($rollbackGroupId));
assertTrue($rbGroupRow === null, 'read_json rollback: gruppen rullades tillbaka efter misslyckad kartinfogning');

// 11. writeConfig.php: JSON and HTML (requires matthiasmullie/minify)
$minifyAutoload = $repoRoot . '/finalfs/composer/minify/autoload.php';
$requireWriteConfig = getenv('SMOKE_REQUIRE_WRITECONFIG') === '1';
if (is_file($minifyAutoload)) {
    $wcJsonResp = httpRequest("{$baseUrl}/writeConfig.php?map=" . urlencode($importedMapId) . '&getJson=y');
    assertTrue($wcJsonResp['status'] === 200, 'writeConfig getJson returnerar 200');
    assertNoPhpFatal($wcJsonResp['body'], 'writeConfig getJson');
    $decodedWcJson = json_decode($wcJsonResp['body'], true);
    assertTrue(is_array($decodedWcJson) && isset($decodedWcJson['projectionCode']), 'writeConfig getJson returnerar giltig Origo-JSON');

    $wcHtmlResp = httpRequest("{$baseUrl}/writeConfig.php?map=" . urlencode($importedMapId) . '&getHtml=y');
    assertTrue($wcHtmlResp['status'] === 200, 'writeConfig getHtml returnerar 200');
    assertNoPhpFatal($wcHtmlResp['body'], 'writeConfig getHtml');
    assertTrue(
        stripos($wcHtmlResp['body'], '<!DOCTYPE html>') !== false && strpos($wcHtmlResp['body'], 'Origo(origoConfig)') !== false,
        'writeConfig getHtml genererar komplett HTML med Origo-initiering'
    );
} elseif ($requireWriteConfig) {
    assertTrue(false, 'writeConfig: matthiasmullie/minify saknas trots SMOKE_REQUIRE_WRITECONFIG=1');
} else {
    echo "SKIP: writeConfig.php (matthiasmullie/minify saknas i finalfs/composer/minify/)\n";
}

// 12. news.php: GET views and POST + CSRF for read/delete
if ($sessionSaveDir !== null) {
    $newsId = 'smoke_news_' . bin2hex(random_bytes(4));
    $newsInsert = pg_query_params(
        $dbh,
        "INSERT INTO {$schema}.news (new_id, abstract, text, reads, deletes) VALUES ($1, $2, $3, '{}', '{}')",
        array($newsId, 'Smoke-nyhet', '<p>Testinnehåll</p>')
    );
    assertTrue($newsInsert !== false, 'news: testnyhet skapades i DB');

    $newsSessId = 'smokenews' . bin2hex(random_bytes(8));
    $newsSessData = 'user|' . serialize(array('id' => 'smoke_user'));
    file_put_contents($sessionSaveDir . '/sess_' . $newsSessId, $newsSessData);
    $newsCookies = array('PHPSESSID' => $newsSessId);

    $newsListResp = httpRequest("{$baseUrl}/news.php?action=list", 'GET', array(), $newsCookies);
    assertTrue($newsListResp['status'] === 200, 'news list returnerar 200');
    assertNoPhpFatal($newsListResp['body'], 'news list');
    assertTrue(strpos($newsListResp['body'], $newsId) !== false, 'news list innehåller testnyheten');

    $newsUnreadResp = httpRequest("{$baseUrl}/news.php?action=unread", 'GET', array(), $newsCookies);
    assertTrue(
        $newsUnreadResp['status'] === 200 && preg_match('/<body>\s*true\s*<\/body>/i', $newsUnreadResp['body']) === 1,
        'news unread returnerar true för oläst nyhet'
    );

    $newsSubjectsResp = httpRequest("{$baseUrl}/news.php?action=subjects", 'GET', array(), $newsCookies);
    assertTrue($newsSubjectsResp['status'] === 200, 'news subjects returnerar 200');
    assertNoPhpFatal($newsSubjectsResp['body'], 'news subjects');
    $newsCsrfMatch = array();
    assertTrue(
        preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/i', $newsSubjectsResp['body'], $newsCsrfMatch) === 1,
        'news subjects innehåller csrf_token'
    );
    $newsCsrfToken = $newsCsrfMatch[1];

    $newsGetDeleteResp = httpRequest("{$baseUrl}/news.php?action=delete&newId=" . urlencode($newsId), 'GET', array(), $newsCookies);
    assertTrue($newsGetDeleteResp['status'] === 400, 'news delete via GET avvisas med 400');

    $newsBadCsrfResp = httpRequest("{$baseUrl}/news.php", 'POST', array(
        'action' => 'read',
        'newId' => $newsId,
        'csrf_token' => 'ogiltig',
    ), $newsCookies);
    assertTrue($newsBadCsrfResp['status'] === 400, 'news read med ogiltig CSRF-token avvisas med 400');

    $newsReadResp = httpRequest("{$baseUrl}/news.php", 'POST', array(
        'action' => 'read',
        'newId' => $newsId,
        'csrf_token' => $newsCsrfToken,
    ), $newsCookies);
    assertTrue($newsReadResp['status'] === 200, 'news read med giltig CSRF-token returnerar 200');
    $newsAfterRead = fetchRow(
        $dbh,
        "SELECT ('smoke_user' = ANY(COALESCE(reads, '{}'::varchar[]))) AS is_read FROM {$schema}.news WHERE new_id = $1",
        array($newsId)
    );
    assertTrue($newsAfterRead !== null && $newsAfterRead['is_read'] === 't', 'news read: användaren lades till i reads');

    $newsDeleteResp = httpRequest("{$baseUrl}/news.php", 'POST', array(
        'action' => 'delete',
        'newId' => $newsId,
        'csrf_token' => $newsCsrfToken,
    ), $newsCookies);
    assertTrue($newsDeleteResp['status'] === 200 || $newsDeleteResp['status'] === 302, 'news delete med giltig CSRF-token lyckas');
    $newsAfterDelete = fetchRow(
        $dbh,
        "SELECT ('smoke_user' = ANY(COALESCE(deletes, '{}'::varchar[]))) AS is_deleted FROM {$schema}.news WHERE new_id = $1",
        array($newsId)
    );
    assertTrue($newsAfterDelete !== null && $newsAfterDelete['is_deleted'] === 't', 'news delete: användaren lades till i deletes');
}

// 13. mapstate.php: POST create, GET retrieve, and invalid id
$mapstatePayload = json_encode(array('center' => array(1770000, 8770000), 'zoom' => 7), JSON_THROW_ON_ERROR);
$msPostResp = httpRequest("{$baseUrl}/mapstate.php", 'POST', array(), array(), $mapstatePayload, 'application/json');
assertTrue($msPostResp['status'] === 200 || $msPostResp['status'] === 201, 'mapstate POST returnerar 200/201');
assertNoPhpFatal($msPostResp['body'], 'mapstate POST');
$msCreated = json_decode($msPostResp['body'], true);
assertTrue(is_array($msCreated) && !empty($msCreated['mapStateId']), 'mapstate POST returnerar mapStateId');
$mapStateId = (string) $msCreated['mapStateId'];

$msGetResp = httpRequest("{$baseUrl}/mapstate.php?mapStateId=" . urlencode($mapStateId));
assertTrue($msGetResp['status'] === 200, 'mapstate GET returnerar 200');
assertNoPhpFatal($msGetResp['body'], 'mapstate GET');
$msFetched = json_decode($msGetResp['body'], true);
assertTrue(is_array($msFetched) && ($msFetched['zoom'] ?? null) === 7, 'mapstate GET returnerar sparat tillstånd');

$msInvalidResp = httpRequest("{$baseUrl}/mapstate.php?mapStateId=inte-ett-uuid");
assertTrue($msInvalidResp['status'] === 400, 'mapstate GET med ogiltigt id avvisas med 400');

// 14. helps completeness: every editable table column and topFormHelpButton() id must exist in map_configs.helps
$helpsRes = pg_query($dbh, "SELECT help_id, abstract FROM {$schema}.helps");
assertTrue($helpsRes !== false, 'helps: kunde läsa map_configs.helps');
$helpsInDb = array();
$emptyHelps = array();
if ($helpsRes !== false) {
    while ($hRow = pg_fetch_assoc($helpsRes)) {
        $helpsInDb[$hRow['help_id']] = true;
        if (trim((string) ($hRow['abstract'] ?? '')) === '') {
            $emptyHelps[] = $hRow['help_id'];
        }
    }
    pg_free_result($helpsRes);
}
assertTrue(empty($emptyHelps), 'helps: inga tomma hjälptexter' . (empty($emptyHelps) ? '' : ' (tomma: ' . implode(', ', $emptyHelps) . ')'));

$colsRes = pg_query_params(
    $dbh,
    "SELECT c.table_name, c.column_name
     FROM information_schema.columns c
     JOIN information_schema.tables t
       ON t.table_schema = c.table_schema AND t.table_name = c.table_name
     WHERE c.table_schema = $1 AND t.table_type = 'BASE TABLE'
     ORDER BY c.table_name, c.ordinal_position",
    array($schema)
);
assertTrue($colsRes !== false, 'helps: kunde läsa information_schema.columns');
$ignoredHelpTables = array('object_identity', 'edit_cursor');
$ignoredHelpIds = array('map:changed');
$expectedHelpIds = array();
if ($colsRes !== false) {
    while ($cRow = pg_fetch_assoc($colsRes)) {
        $tbl = $cRow['table_name'];
        if (in_array($tbl, $ignoredHelpTables, true)) {
            continue;
        }
        $type = rtrim($tbl, 's');
        $hid = $type . ':' . $cRow['column_name'];
        if (in_array($hid, $ignoredHelpIds, true)) {
            continue;
        }
        $expectedHelpIds[$hid] = true;
    }
    pg_free_result($colsRes);
}

$admIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($admDir));
foreach ($admIterator as $admFile) {
    if ($admFile->getExtension() !== 'php') {
        continue;
    }
    $admSrc = file_get_contents($admFile->getPathname());
    if ($admSrc !== false && preg_match_all("/topFormHelpButton\(\s*'([^']+)'\s*\)/", $admSrc, $topMatches) > 0) {
        foreach ($topMatches[1] as $topHelpId) {
            $expectedHelpIds[$topHelpId] = true;
        }
    }
}

$missingHelps = array_keys(array_diff_key($expectedHelpIds, $helpsInDb));
$orphanHelps = array_keys(array_diff_key($helpsInDb, $expectedHelpIds));
assertTrue(
    empty($missingHelps),
    'helps: alla kolumner och topFormHelpButton()-id:n finns i 060.origo.sql' . (empty($missingHelps) ? '' : ' (saknas: ' . implode(', ', $missingHelps) . ')')
);
assertTrue(
    empty($orphanHelps),
    'helps: inga föräldralösa help_id:n i 060.origo.sql' . (empty($orphanHelps) ? '' : ' (överflödiga: ' . implode(', ', $orphanHelps) . ')')
);

pg_close($dbh);
echo "\nAlla {$passed} smoke-kontroller passerade.\n";
