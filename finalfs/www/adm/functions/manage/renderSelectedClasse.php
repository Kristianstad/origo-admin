<?php

function renderSelectedClasse(
    string $classeId,
    array $configTables,
    array &$inheritPosts,
    array $helps,
    ?array $failedUpdate
): void {
    $inheritPosts['_viewDepth']++;
    $formChanged = (bool) ($inheritPosts['_formChanged'] ?? false);
    $classe = resolveSelectedTarget('classe', $classeId, $configTables, $failedUpdate, $formChanged);
    $inheritPosts['_formChanged'] = $formChanged;

    if (empty(targetConfig($classe))) {
        return;
    }

    $operationTables = array();
    foreach (array('infogroups', 'layers', 'tables') as $operationTable) {
        if (isset($configTables[$operationTable])) {
            $operationTables[$operationTable] = $configTables[$operationTable];
        }
    }

    printClasseForm($classe, $operationTables, $inheritPosts, typeHelps('classe', $helps));
    printChildSelectRow(
        'childSelectHr',
        $classe,
        array(array('infogroups', 'Informationsgrupp'), array('layers', 'Lager'), array('tables', 'Tabell')),
        $inheritPosts
    );
}
