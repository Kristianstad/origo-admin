<?php

function pgNewsArray(&$dbh)
{
    $configSchema = configValue('configSchema');
    if (!$dbh)
    {
        throw new RuntimeException("Error in connection: " . pg_last_error());
    }
    $result = pg_query($dbh, 'SELECT * FROM '.$configSchema.'.news ORDER BY "date" DESC');
    if ($result === false)
    {
        throw new RuntimeException("Error in SQL query: " . pg_last_error($dbh));
    }
    $rows = pg_fetch_all($result);
    pg_free_result($result);
    return $rows;
}
