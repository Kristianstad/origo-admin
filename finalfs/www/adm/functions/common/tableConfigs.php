<?php

function tableConfigs($table, $configTablesOrDbh)
{
    // pg_connect() returns a PgSql\Connection object since PHP 8.1, not a resource
    if (is_resource($configTablesOrDbh) || $configTablesOrDbh instanceof \PgSql\Connection)
    {
        $configSchema = configValue('configSchema');
        return allFromTable($configTablesOrDbh, $configSchema, $table);
    }
    elseif (is_array($configTablesOrDbh) && !empty($configTablesOrDbh[$table]))
    {
        return $configTablesOrDbh[$table];
    }
    else
    {
        throw new InvalidArgumentException("Invalid table config source for table '{$table}'.");
    }
}
