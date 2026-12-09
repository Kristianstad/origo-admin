<?php
/**
 * Generates the Azure authorization URL
 */
function getAzureAuthUrl()
{
    $provider = getAzureProvider();
    $authUrl = $provider->getAuthorizationUrl([
        //'prompt' => 'select_account'   // Allows the user to choose an account
    ]);

    $_SESSION['oauth2state'] = $provider->getState();
    return $authUrl;
}
