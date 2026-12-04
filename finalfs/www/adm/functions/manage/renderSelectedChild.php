<?php

function renderSelectedChild(
    array $idPosts,
    array $configTables,
    array &$inheritPosts,
    array $helps,
    ?array $failedUpdate
): void {
    if (empty($idPosts)) {
        return;
    }

    $inheritPosts['_viewDepth']++;
    $childIdKey = array_key_first($idPosts);
    if (!is_string($childIdKey) || !str_ends_with($childIdKey, 'Id')) {
        invalidTarget('manage');
    }
    $childType = substr($childIdKey, 0, -2);
    $childTable = typeTableName($childType);
    if (!array_key_exists($childTable, $configTables)) {
        invalidTarget('manage');
    }

    $childId = (string) $idPosts[$childIdKey];
    $formFunction = 'print' . ucfirst($childType) . 'Form';
    if (!function_exists($formFunction)) {
        invalidTarget('manage');
    }

    $formChanged = (bool) ($inheritPosts['_formChanged'] ?? false);
    $childFullTarget = resolveSelectedTarget($childType, $childId, $configTables, $failedUpdate, $formChanged);
    $inheritPosts['_formChanged'] = $formChanged;
    $typeHelps = typeHelps($childType, $helps);

    if ($childType === 'layer') {
        $layerServiceFormats = array();
        $layerSourceId = targetConfigParam($childFullTarget, 'source');
        if (!empty($layerSourceId)) {
            $layerSource = arrayColumnSearch($layerSourceId, 'source_id', $configTables['sources']);
            $layerServiceId = $layerSource['service'] ?? null;
            if (!empty($layerServiceId)) {
                setTargetConfigParam($childFullTarget, 'service_id', $layerServiceId);
                $layerService = arrayColumnSearch($layerServiceId, 'service_id', $configTables['services']);
                setTargetConfigParam($childFullTarget, 'service_restricted', $layerService['restricted']);
                $layerServiceFormats = pgArrayToPhp($layerService['formats']);
            }
        }

        $selectables = array_merge(metadataSelectables($configTables), array(
            'formats' => $layerServiceFormats,
            'sources' => array_column($configTables['sources'], 'source_id')
        ));

        $operationTables = array('maps' => $configTables['maps'], 'groups' => $configTables['groups']);
        if (isset($configTables['classes'])) {
            $operationTables['classes'] = $configTables['classes'];
        }
        if (isset($configTables['infogroups'])) {
            $operationTables['infogroups'] = $configTables['infogroups'];
        }
        printLayerForm($childFullTarget, $selectables, $operationTables, $inheritPosts, $typeHelps);
    } elseif ($childType === 'source') {
        $sourceServiceId = targetConfigParam($childFullTarget, 'service');
        if (!empty($sourceServiceId)) {
            $sourceService = arrayColumnSearch($sourceServiceId, 'service_id', $configTables['services']);
            setTargetConfigParam($childFullTarget, 'service_type', $sourceService['type']);
        }

        $selectables = array_merge(
            array(
                'services' => array_column($configTables['services'], 'service_id'),
                'tilegrids' => array_column($configTables['tilegrids'], 'tilegrid_id')
            ),
            metadataSelectables($configTables, false)
        );

        printSourceForm($childFullTarget, $selectables, $inheritPosts, $typeHelps);
    } elseif ($childType === 'table') {
        $selectables = metadataSelectables($configTables);
        $tableId = targetConfigParam($childFullTarget, 'table_id');
        $databaseId = substr($tableId, 0, strpos($tableId, '.'));
        $connectionString = arrayColumnSearch($databaseId, 'database_id', $configTables['databases'])['connectionstring'];

        $operationTables = array();
        if (isset($configTables['classes'])) {
            $operationTables['classes'] = $configTables['classes'];
        }
        if (isset($configTables['infogroups'])) {
            $operationTables['infogroups'] = $configTables['infogroups'];
        }
        printTableForm($childFullTarget, $connectionString, $selectables, $operationTables, $inheritPosts, $typeHelps);
    } elseif ($childType === 'searchtable') {
        $selectables = array(
            'tables' => array_column($configTables['tables'], 'table_id')
        );
        printSearchtableForm($childFullTarget, $selectables, $inheritPosts, $typeHelps);
    } elseif ($childType === 'control' || $childType === 'plugin') {
        $formFunction($childFullTarget, array('maps' => $configTables['maps']), $inheritPosts, $typeHelps);
    } else {
        $formFunction($childFullTarget, $inheritPosts, $typeHelps);
    }
}
