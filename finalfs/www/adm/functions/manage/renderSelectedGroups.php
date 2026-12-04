<?php

function renderSelectedGroups(
    array $groupIdsArray,
    array $configTables,
    array &$inheritPosts,
    array $helps,
    ?array $failedUpdate
): void {
    $tmpGroupIds = $groupIdsArray;
    $parent = array_shift($tmpGroupIds);
    $totGroupLevels = count($groupIdsArray);
    $groupLevel = 1;

    foreach ($groupIdsArray as $groupId) {
        $inheritPosts['_viewDepth']++;
        $formChanged = (bool) ($inheritPosts['_formChanged'] ?? false);
        $group = resolveSelectedTarget('group', $groupId, $configTables, $failedUpdate, $formChanged);
        $inheritPosts['_formChanged'] = $formChanged;
        $inheritPosts['groupId'] = $groupId;

        if (!empty(targetConfig($group))) {
            if (count($tmpGroupIds) > 0) {
                $parent = $parent . ',' . array_shift($tmpGroupIds);
            }

            printGroupForm(
                $group,
                array('maps' => $configTables['maps'], 'groups' => $configTables['groups']),
                $inheritPosts,
                typeHelps('group', $helps)
            );

            $groupChildSelects = array(array('groups', 'Grupp', $parent), array('layers', 'Lager'));
            if ($groupLevel == $totGroupLevels && isset($inheritPosts['layerId'])) {
                $groupChildSelects = array(array('layers', 'Lager'), array('groups', 'Grupp', $parent));
            }
            printChildSelectRow('overflowHr', $group, $groupChildSelects, $inheritPosts, $groupLevel);
            $groupLevel++;
        }
    }
}
