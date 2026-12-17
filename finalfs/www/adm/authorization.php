<?php
/*
authorization.php
 ├─ explicit require_once for needed files in ./functions/common
 ├─ includeDirectory("./functions/authorization")
 ├─ ensureSessionWritable()                  [common] – starts the session in writable mode
 ├─ (if authMethod === 'ldap') dbh() + initUserLdap($dbh)   [common]
 └─ routes based on GET/POST:
     ├─ ?logout          → logout()                    [authorization]
     ├─ ?displaylogout   → displayLogout()             [authorization]
     ├─ (logged in, no SERVICE param) → displayLogout()
     ├─ POST             → login($dbh)                 [authorization]
     └─ otherwise        → displayLogin()              [authorization]
*/

// Tell browsers to not cache response
header("Cache-Control: must-revalidate, max-age=0, s-maxage=0, no-cache, no-store");

// Expose specific functions
require_once("./functions/includeDirectory.php");
require_once("./functions/common/clearAuthSession.php");
require_once("./functions/common/configValue.php");
require_once("./functions/common/dbh.php");
require_once("./functions/common/ensureSessionWritable.php");
require_once("./functions/common/getCookieOptions.php");
require_once("./functions/common/initUserLdap.php");

// Expose all functions in given folders
includeDirectory("./functions/authorization");

$authMethod = configValue('authMethod');

// Start the session – WE MUST BE ABLE TO WRITE to it
ensureSessionWritable();

$dbh = null;

if ($authMethod === 'ldap') {
    $dbh = dbh();
    initUserLdap($dbh);
}

if (isset($_GET['logout'])) {
    logout();
}
elseif (isset($_GET['displaylogout']) || (!isset($_GET['SERVICE']) && !empty($_SESSION['user']))) {
    displayLogout();
}
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($authMethod !== 'ldap') {
        $dbh = dbh();
    }
    login($dbh);
}
else {
    displayLogin();
}

if (session_status() === PHP_SESSION_ACTIVE)
{
    session_write_close();
}

if (isset($dbh) && $dbh) {
    pg_close($dbh);
}

exit(0);
