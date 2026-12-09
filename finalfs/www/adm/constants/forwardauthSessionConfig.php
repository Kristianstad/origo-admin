<?php
/**
 * General session configuration for the application
 *
 * Used by forwardauth.php, azure-callback.php, etc.
 */

$forwardauthSessionConfig = [
    // Base lifetime on login
    'baseLifetime'     => 60 * 60 * 24 * 10,      // 10 days

    // Sliding expiration - how much the session is extended on activity
    'slideExtension'   => 60 * 60 * 24 * 5,       // +5 days per valid request

    // Absolute maximum session lifetime (security limit)
    'absoluteMax'      => 60 * 60 * 24 * 30,      // 30 days
];
