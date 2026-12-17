<?php
/*
news.php
 ├─ explicit require_once for needed files in ./functions/common
 ├─ includeDirectory("./functions/news")     → loads all 8 function files below
 ├─ readAndCloseSession()                    [common]
 ├─ dbh()                                    [common] – opens Postgres connection
 ├─ initUserLdap($dbh)                       [common] – only if authMethod === 'ldap'
 ├─ generateCsrfToken() / validateCsrfToken()[common] – CSRF protection for mutating POST (delete/read)
 ├─ pgNewsArray($dbh)                        → fetches ALL news from the database
 ├─ userNews($username, $pgNewsArray)        → filters out news the user has deleted
 ├─ selectNew($userNews, $newId)             → picks ONE news item from the list (if newId is given)
 └─ switch on $action:
     ├─ 'list'      → printNewsList($userNews)
     ├─ 'load'      → printNews($dbh, $username, $selectedNew, $return)
     ├─ 'delete'    → (POST + csrf_token) readDelete($dbh, $username, $selectedNew, 'delete') + redirect
     ├─ 'read'      → (POST + csrf_token) readDelete($dbh, $username, $selectedNew, 'read')
     ├─ 'subjects'  → printNewsSubjects($dbh, $username, $userNews, $csrfToken) → calls printNews() internally
     └─ 'unread'    → testUnread($username, $userNews)
*/

header("Cache-Control: must-revalidate, max-age=0, s-maxage=0, no-cache, no-store");

require_once("./functions/includeDirectory.php");
require_once("./functions/common/configValue.php");
require_once("./functions/common/dbh.php");
require_once("./functions/common/ensureSessionWritable.php");
require_once("./functions/common/escapeHtml.php");
require_once("./functions/common/generateCsrfToken.php");
require_once("./functions/common/pgArrayToPhp.php");
require_once("./functions/common/readAndCloseSession.php");
require_once("./functions/common/sqlQueryError.php");
require_once("./functions/common/toPgArrayLiteral.php");
require_once("./functions/common/validateCsrfToken.php");
includeDirectory("./functions/news");

$authMethod = configValue('authMethod');

readAndCloseSession();
$dbh = null;

if ($authMethod === 'ldap') {
    require_once("./functions/common/clearAuthSession.php");
    require_once("./functions/common/getCookieOptions.php");
    require_once("./functions/common/initUserLdap.php");
    $dbh = dbh();
    initUserLdap($dbh);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    $action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');
    $newId  = (string) ($_POST['newId'] ?? $_GET['newId'] ?? '');
} else {
    $action = (string) ($_GET['action'] ?? '');
    $newId  = (string) ($_GET['newId'] ?? '');
}
$return = isset($_GET['return']) ? explode(',', $_GET['return']) : [];

$isLoggedIn = isset($_SESSION['user']) && $_SESSION['user'] !== false;
$csrfToken = '';

if ($isLoggedIn) {
    $csrfToken = generateCsrfToken();

    if ($action === 'delete' || $action === 'read') {
        $csrfValid = $method === 'POST' && validateCsrfToken(isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null);
        session_write_close();

        if (!$csrfValid) {
            if (isset($dbh) && $dbh) {
                pg_close($dbh);
            }
            http_response_code(400);
            echo 'Ogiltig eller saknad säkerhetstoken. Ladda om sidan och försök igen.';
            exit;
        }

        ignore_user_abort(true);
        $username = $_SESSION['user']['id'];
        if ($authMethod !== 'ldap') {
            $dbh = dbh();
        }
        try {
            $pgNewsArray = pgNewsArray($dbh);
        } catch (RuntimeException $e) {
            error_log('news.php: ' . $e->getMessage());
            ignore_user_abort(false);
            if (isset($dbh) && $dbh) {
                pg_close($dbh);
            }
            http_response_code(500);
            echo 'Ett databasfel uppstod.';
            exit;
        }
        $userNews    = userNews($username, $pgNewsArray);
        $selectedNew = $newId !== '' ? selectNew($userNews, $newId) : null;

        if (!empty($selectedNew) && !in_array($username, $selectedNew[$action . 's'] ?? [], true)) {
            readDelete($dbh, $username, $selectedNew, $action);
        } elseif ($action === 'delete') {
            header('Location: ?action=subjects');
        }

        ignore_user_abort(false);
        if (isset($dbh) && $dbh) {
            pg_close($dbh);
        }
        exit;
    }

    session_write_close();
}

// === Start of page ===
echo <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
HTML;

require "./styles/news.css";

echo <<<HTML
</style>
</head>
<body>
HTML;

// === Content ===
if ($isLoggedIn) {
    ignore_user_abort(true);

    $username = $_SESSION['user']['id'];

    if ($authMethod !== 'ldap') {
        $dbh = dbh();
    }

    try {
        $pgNewsArray = pgNewsArray($dbh);
    } catch (RuntimeException $e) {
        error_log('news.php: ' . $e->getMessage());
        $pgNewsArray = null;
        http_response_code(500);
        echo '<b style="color:#ff0000">Ett databasfel uppstod.</b>';
    }

    if ($pgNewsArray !== null) {
        $userNews    = userNews($username, $pgNewsArray);

        $selectedNew = null;
        if ($newId !== '') {
            $selectedNew = selectNew($userNews, $newId);
        }

        if ($action === 'list') {
            printNewsList($userNews);
        }
        elseif ($action === 'load' && !empty($selectedNew)) {
            printNews($dbh, $username, $selectedNew, $return);
        }
        elseif ($action === 'subjects') {
            printNewsSubjects($dbh, $username, $userNews, $csrfToken);
        }
        elseif ($action === 'unread') {
            testUnread($username, $userNews);
        }
    }

    ignore_user_abort(false);
} else {
    echo '<b style="color:#000000">Ej inloggad!</b>';
}

if (isset($dbh) && $dbh) {
    pg_close($dbh);
}

// === End of page ===
echo <<<HTML
</body>
</html>
HTML;
