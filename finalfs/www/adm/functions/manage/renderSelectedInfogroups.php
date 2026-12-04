<?php

function renderSelectedInfogroups(
    array $infogroupIdsArray,
    array $configTables,
    array &$inheritPosts,
    array $helps,
    ?array $failedUpdate
): void {
    $infogroupLevel = 1;
    foreach ($infogroupIdsArray as $infogroupId) {
        $inheritPosts['_viewDepth']++;
        $formChanged = (bool) ($inheritPosts['_formChanged'] ?? false);
        $infogroup = resolveSelectedTarget('infogroup', $infogroupId, $configTables, $failedUpdate, $formChanged);
        $inheritPosts['_formChanged'] = $formChanged;
        $inheritPosts['infogroupId'] = $infogroupId;

        if (!empty(targetConfig($infogroup))) {
            $operationTables = array();
            foreach (array('classes', 'infogroups', 'layers', 'tables') as $operationTable) {
                if (isset($configTables[$operationTable])) {
                    $operationTables[$operationTable] = $configTables[$operationTable];
                }
            }
            printInfogroupForm($infogroup, $operationTables, $inheritPosts, typeHelps('infogroup', $helps));
            printChildSelectRow(
                'overflowHr',
                $infogroup,
                array(array('infogroups', 'Informationsgrupp'), array('layers', 'Lager'), array('tables', 'Tabell')),
                $inheritPosts,
                $infogroupLevel
            );
        }
        $infogroupLevel++;
    }
}
