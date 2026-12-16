<?php
declare(strict_types=1);

// Prints login statistics for AD users from the full adusers table rows.
function printAduserDetails(array $allAdusers): void
{
    printUniqueLogins(array_column($allAdusers, 'lastlogin'));
}
