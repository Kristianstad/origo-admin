<?php
/**
 * Clean loader for authorization (login + displayLogin)
 * Used by Traefik ForwardAuth redirect + form POST
 * No HTML output before PHP logic!
 */
chdir('../adm/');
require ('authorization.php');
