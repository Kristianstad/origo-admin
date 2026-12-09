<?php
/**
 * Azure AD (Microsoft Entra ID) configuration
 */

$azureConfig = [
    'clientId'       => 'xxx',                    												// Required
    'clientSecret'   => 'xxx',                													// Required
    'redirectUri'    => 'https://your.domain.com/php/forwardauth/azure-callback-loader.php',	// Change!
    'tenant'         => 'common',          														// 'common' = all accounts, or specify your Tenant ID
    'scopes'         => [
        'openid',
        'profile',
        'email',
        'offline_access',
        'User.Read',
        'GroupMember.Read.All'
    ]
];
