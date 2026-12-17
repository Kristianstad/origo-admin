<?php

function isArrayColumn($column)
{
    $arrayColumns = configValue('arrayColumns');
    if (is_string($column) && !empty($column))
    {
        return in_array($column, $arrayColumns);
    }
    else
    {
        die("isArrayColumn($column) failed!");
    }
}
