<?php

// Takes an id and a table name as parameters.
// Returns a sql-query string for deleting the row in the table that has given id as primary key
function deleteIdSql($id, $tableName)
{
    $configSchema = configValue('configSchema');
    $tablePkColumn=pkColumnOfTable($tableName);
    return array(
        'sql' => "DELETE FROM $configSchema.$tableName WHERE $tablePkColumn = $1",
        'params' => array($id)
    );
}
