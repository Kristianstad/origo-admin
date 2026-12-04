<?php

function handleUpdateCommand(string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array
{
    $result = array(
        'ok' => true,
        'command' => 'update',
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

    $statements = array(sqlForUpdate($fullTarget, $updatePosts));
    $idRenames = array();
    $newId = (string) ($updatePosts['update' . ucfirst($typeTablePkColumn)] ?? $id);
    if ($newId !== $id) {
        $idRenames = idRenames($typeTableName, $id, $newId, $configTables);
        $statements = array_merge($statements, sqlForIdChange($idRenames, $configTables));
    }

    $result['statements'] = $statements;
    $result['changedTarget'] = $target;
    $result['idRenames'] = $idRenames;
    $result['updatePosts'] = $updatePosts;
    $result['history'] = array(
        'action' => 'update',
        'before' => $config,
        'newId' => $newId
    );

    return $result;
}
