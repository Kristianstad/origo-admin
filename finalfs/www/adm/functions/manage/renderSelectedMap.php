<?php

function renderSelectedMap(
    string $mapId,
    array $configTables,
    array $groupIdsArray,
    array &$inheritPosts,
    array $helps,
    ?array $failedUpdate
): void {
    $inheritPosts['_viewDepth']++;
    $formChanged = (bool) ($inheritPosts['_formChanged'] ?? false);
    $map = resolveSelectedTarget('map', $mapId, $configTables, $failedUpdate, $formChanged);
    $inheritPosts['_formChanged'] = $formChanged;

    if (empty(targetConfig($map))) {
        return;
    }

    $selectables = array(
        'footers' => array_column($configTables['footers'], 'footer_id'),
        'tilegrids' => array_column($configTables['tilegrids'], 'tilegrid_id')
    );

    printMapForm($map, $selectables, $inheritPosts, typeHelps('map', $helps));

    if (!empty($groupIdsArray)) {
        $inheritPosts['groupId'] = $groupIdsArray[0];
    }

    $mapChildSelects = array(array('groups', 'Grupp'), array('layers', 'Lager'), array('controls', 'Kontroll'));
    if (isset($inheritPosts['layerId']) && !isset($inheritPosts['groupId'])) {
        $mapChildSelects = array(array('layers', 'Lager'), array('groups', 'Grupp'), array('controls', 'Kontroll'));
    } elseif (isset($inheritPosts['controlId'])) {
        $mapChildSelects = array(array('controls', 'Kontroll'), array('groups', 'Grupp'), array('layers', 'Lager'));
    }

    printChildSelectRow('childSelectHr', $map, $mapChildSelects, $inheritPosts);
}
