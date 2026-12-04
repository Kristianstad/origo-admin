<?php

function renderSelectedDatabase(
    string $databaseId,
    array $configTables,
    array &$inheritPosts,
    array $helps,
    ?array $failedUpdate
): void {
    $inheritPosts['_viewDepth']++;
    $formChanged = (bool) ($inheritPosts['_formChanged'] ?? false);
    $database = resolveSelectedTarget('database', $databaseId, $configTables, $failedUpdate, $formChanged);
    $inheritPosts['_formChanged'] = $formChanged;

    if (empty(targetConfig($database))) {
        return;
    }

    printDatabaseForm($database, $inheritPosts, typeHelps('database', $helps));

    $databaseSchemaPrefix = $databaseId . '.';
    $databaseSchemas = array_filter(
        array_column($configTables['schemas'], 'schema_id'),
        function ($schemaId) use ($databaseSchemaPrefix) {
            return str_starts_with($schemaId, $databaseSchemaPrefix);
        }
    );

    setTargetConfigParam($database, 'schemas', '{' . implode(',', $databaseSchemas) . '}');
    printChildSelectRow('childSelectHr', $database, array(array('schemas', 'Schema')), $inheritPosts);
}
