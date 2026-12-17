<?php

function initUserLdap(&$dbh = false)
{
    // If the user is already logged in and the session is not too old -> skip
    if (
        isset($_SESSION['user']['id']) &&
        isset($_SESSION['login_time_stamp']) &&
        (time() - $_SESSION['login_time_stamp']) < 36000
    ) {
        return false;
    }

    $cookieConfig = configValue('cookieConfig');
    $adldapConfig = configValue('adldapConfig');
    $adGroupFilter = configValue('adGroupFilter');
    $configSchema = configValue('configSchema');

    $cookieName     = $cookieConfig['cookieName'];
    $cookieLifetime = $cookieConfig['cookieLifetime'];
	
    // === Smart cookie extension ===
    // Runs only if we already have a valid session user
    if (isset($_SESSION['user']['id']) && isset($_COOKIE[$cookieName])) {
        $refreshThreshold = $cookieLifetime / 2;
        $lastRefresh = (int)($_COOKIE[$cookieName . '_last_refresh'] ?? 0);

        if ((time() - $lastRefresh) > $refreshThreshold) {
            $options = getCookieOptions(time() + $cookieLifetime);

            // Extend the actual cookie
            setcookie($cookieName, $_COOKIE[$cookieName], $options);

            // Store when we last extended it
            setcookie($cookieName . '_last_refresh', (string)time(), $options);
        }
    }

    // === Try to fetch and decrypt the cookie ===
    $origoUserId = $_COOKIE[$cookieName] ?? $_POST[$cookieName] ?? null;

    if ($origoUserId === null) {
        clearAuthSession();
        return true;
    }

    // Decrypt
    $decoded = base64_decode($origoUserId, true);
    if ($decoded === false || strpos($decoded, '::') === false) {
        clearAuthSession();
        return true;
    }

    list($encrypted_data, $iv) = explode('::', $decoded, 2);

    $user = openssl_decrypt($encrypted_data, 'aes-256-cbc', $cookieConfig['cookieKey'], 0, $iv);

    // Simple username validation
    if ($user === false || !preg_match('/^[a-z0-9._-]{2,64}$/i', $user)) {
        clearAuthSession();
        return true;
    }

    $user = strtolower($user);

    // === Fetch user info from LDAP ===
    require_once('../../composer/adldap2/autoload.php');
    try {
        $ad = new Adldap\Adldap();
        $ad->addProvider($adldapConfig);
        $provider = $ad->connect();

        $userInfo = $provider->search()->users()->findBy('cn', $user);
        if (empty($userInfo)) {
            $userInfo = $provider->search()->users()->findBy('samaccountname', $user);
        }

        if (empty($userInfo)) {
            clearAuthSession();
            return true;
        }

        $name       = $userInfo->getDisplayName() ?? '';
        $email      = $userInfo->getEmail() ?? '';
        $company    = $userInfo->getCompany() ?? '';
        $department = $userInfo->getDepartment() ?? '';
        $adgroups = array_map(function ($group) { return mb_strtolower($group, 'UTF-8'); }, array_values($userInfo->getGroupNames(true)));
        $adGroupFilter = array_map(function ($group) { return mb_strtolower($group, 'UTF-8'); }, $adGroupFilter);
        $adgroups = array_diff($adgroups, $adGroupFilter);
    } catch (Exception $e) {
        error_log('LDAP error in initUserLdap: ' . $e->getMessage());
        clearAuthSession();
        return true;
    }

    // === Write to session (also works after read_and_close) ===
    ensureSessionWritable();

    $_SESSION['user'] = [
        'id'     => $user,
        'mail'   => $email,
        'groups' => $adgroups,
    ];
    $_SESSION['login_time_stamp'] = time();
    session_write_close();

    // === Update the database (parameterized SQL) ===
    $dbclose = false;
    if (!$dbh) {
        $dbh = dbh();
        $dbclose = true;
    }

    if ($dbh) {
        $adgroupsStr = '{' . implode(',', $adgroups) . '}';

        // Check if the user already exists
        $checkSql = "SELECT 1 FROM {$configSchema}.adusers WHERE aduser_id = $1";
        $checkResult = pg_query_params($dbh, $checkSql, [$user]);

        if ($checkResult && pg_num_rows($checkResult) === 0) {
            $insertSql = "INSERT INTO {$configSchema}.adusers (aduser_id) VALUES ($1)";
            pg_query_params($dbh, $insertSql, [$user]);
        }

        $updateSql = "
			UPDATE {$configSchema}.adusers
			SET name = $1,
				email = $2,
				company = $3,
				department = $4,
				adgroups = $5,
				lastlogin = now()
			WHERE aduser_id = $6
		";

        $result = pg_query_params($dbh, $updateSql, [
            $name,
            $email,
            $company,
            $department,
            $adgroupsStr,
            $user
        ]);

        if (!$result) {
            error_log('SQL error in initUserLdap: ' . pg_last_error($dbh));
        }

        if ($dbclose) {
            pg_close($dbh);
            $dbh = false;
        }
    }

    return true;
}
