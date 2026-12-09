<?php
/**
 * Helper function to clear the auth session. Used by initUserLdap.
 */
function clearAuthSession(): void
{
    ensureSessionWritable();

    $_SESSION['user'] = false;
    $_SESSION['login_time_stamp'] = time();

    session_write_close();
}
