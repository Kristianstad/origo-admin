<?php

function updateLastUse($dbh, string $id): void
{
    $table = getMapStatesTable($dbh);
    pg_query_params($dbh, "UPDATE $table SET lastuse = NOW() WHERE mapstate_id = $1", array($id));
}
