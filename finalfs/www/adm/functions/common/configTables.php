<?php

// Loads rows from configuration tables with the expected id column.
// Returns an associative array keyed by table name.
function configTables(&$dbh)
{
    $configSchema = configValue('configSchema');
    $configTables=array();
    foreach (configTableNames($dbh) as $table)
    {
        $configTables[$table]=allFromTable($dbh, $configSchema, $table);
    }
    return $configTables;
}
