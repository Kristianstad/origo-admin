<?php

function renderSelectedSchema(
    string $schemaId,
    array $configTables,
    array &$inheritPosts,
    array $helps,
    ?array $failedUpdate
): void {
    $inheritPosts['_viewDepth']++;
    $formChanged = (bool) ($inheritPosts['_formChanged'] ?? false);
    $schema = resolveSelectedTarget('schema', $schemaId, $configTables, $failedUpdate, $formChanged);
    $inheritPosts['_formChanged'] = $formChanged;

    if (empty(targetConfig($schema))) {
        return;
    }

    $selectables = metadataSelectables($configTables);
    printSchemaForm($schema, $selectables, $inheritPosts, typeHelps('schema', $helps));

    $schemaTablePrefix = $schemaId . '.';
    $schemaTables = array_filter(
        array_column($configTables['tables'], 'table_id'),
        function ($tableId) use ($schemaTablePrefix) {
            return str_starts_with($tableId, $schemaTablePrefix);
        }
    );

    setTargetConfigParam($schema, 'tables', '{' . implode(',', $schemaTables) . '}');
    printChildSelectRow('childSelectHr', $schema, array(array('tables', 'Tabell')), $inheritPosts);
}
