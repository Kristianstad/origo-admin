<?php

function handleCopyCommand(string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array
{
    $result = array(
        'ok' => true,
        'command' => 'copy',
        'type' => $type,
        'typeTableName' => $typeTableName,
        'typeTablePkColumn' => $typeTablePkColumn,
        'error' => null,
        'notice' => null,
        'statements' => array(),
        'changedTarget' => null,
        'idRenames' => array(),
        'affectedMaps' => array(),
        'trackAffectedMaps' => false,
        'refreshCategories' => true,
        'history' => null,
        'failedUpdate' => null,
        'updatePosts' => array(),
        'postUpdates' => array(),
        'alreadyCommitted' => false
    );

    if (!isset($post[$type . 'Id'])) {
        return $result;
    }

    $id = (string) $post[$type . 'Id'];
    $target = makeBasicTarget($type, $id);
    $fullTarget = toFullTarget($target, $configTables);
    $config = targetConfig($fullTarget);

    $updatePosts = prepareUpdatePosts($type, $id, $post, $config, $configTables);
    $updateValid = true;
    validateUpdate($updatePosts, $configTables, $updateValid);
    if (!$updateValid) {
        $failedValues = array();
        foreach ($updatePosts as $key => $value) {
            $failedValues[lcfirst(substr($key, 6))] = $value;
        }
        $result['ok'] = false;
        $result['failedUpdate'] = array(
            'type' => $type,
            'id' => $id,
            'values' => $failedValues
        );
        return $result;
    }

    $pkUpdateKey = 'update' . ucfirst($typeTablePkColumn);
    $copyId = isset($post[$pkUpdateKey]) ? (string) $post[$pkUpdateKey] : $id;
    while (!isIdUniqueInTable($copyId, $typeTablePkColumn, $configTables[$typeTableName])) {
        $copyId .= '-kopia';
    }

    setTargetConfigParam($fullTarget, $typeTablePkColumn, $copyId);
    $updatePosts[$pkUpdateKey] = $copyId;
    if ($typeTableName === 'maps') {
        $updatePosts['updateChanged'] = 't';
    }

    $result['statements'][] = insertIdSql($copyId, $typeTableName);
    $result['statements'][] = sqlForUpdate($fullTarget, $updatePosts);
    $result['changedTarget'] = $target;
    $result['updatePosts'] = $updatePosts;
    $result['history'] = array(
        'action' => 'copy',
        'before' => null,
        'newId' => $copyId
    );
    $result['postUpdates'] = array(
        'selectId' => $copyId
    );

    return $result;
}
