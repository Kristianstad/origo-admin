<?php

function handleOperationCommand(string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array
{
    $result = array(
        'ok' => true,
        'command' => 'operation',
        'type' => $type,
        'typeTableName' => $typeTableName,
        'typeTablePkColumn' => $typeTablePkColumn,
        'error' => null,
        'notice' => null,
        'statements' => array(),
        'changedTarget' => null,
        'idRenames' => array(),
        'affectedMaps' => array(),
        'trackAffectedMaps' => true,
        'refreshCategories' => false,
        'history' => null,
        'failedUpdate' => null,
        'updatePosts' => array(),
        'postUpdates' => array(),
        'alreadyCommitted' => false
    );

    if (!isset($post[$type . 'Id'])) {
        return $result;
    }

    $target = makeBasicTarget($type, (string) $post[$type . 'Id']);
    $parentKey = null;
    foreach (array('map', 'group', 'classe', 'infogroup') as $possibleParentKey) {
        if (!empty($post['to' . ucfirst($possibleParentKey) . 'Id']) || !empty($post['from' . ucfirst($possibleParentKey) . 'Id'])) {
            $parentKey = $possibleParentKey;
            break;
        }
    }

    if ($parentKey === null) {
        return $result;
    }

    $operation = null;
    $parentPkColumnValue = null;
    if (!empty($post['to' . ucfirst($parentKey) . 'Id'])) {
        $operation = 'add';
        $parentPkColumnValue = (string) $post['to' . ucfirst($parentKey) . 'Id'];
    } elseif (!empty($post['from' . ucfirst($parentKey) . 'Id'])) {
        $operation = 'remove';
        $parentPkColumnValue = (string) $post['from' . ucfirst($parentKey) . 'Id'];
    }

    if ($operation !== null && $parentPkColumnValue !== null) {
        $operationParent = toFullTarget(makeBasicTarget($parentKey, $parentPkColumnValue), $configTables);
        $result['statements'][] = sqlForOperation($operation, $target, $operationParent);
        $result['changedTarget'] = $target;
    }

    return $result;
}
