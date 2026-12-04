<?php

function metadataSelectables(array $configTables, bool $includeOriginsAndUpdates = true): array
{
    $selectables = array(
        'contacts' => array_combine(
            array_column($configTables['contacts'], 'contact_id'),
            array_column($configTables['contacts'], 'name')
        )
    );
    if ($includeOriginsAndUpdates) {
        $selectables['origins'] = array_combine(
            array_column($configTables['origins'], 'origin_id'),
            array_column($configTables['origins'], 'name')
        );
        $selectables['updates'] = array_column($configTables['updates'], 'update_id');
    }
    return $selectables;
}
