<?php

function handleDeleteCommand($dbh, string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array
{
    $result = array(
        'ok' => true,
        'command' => 'delete',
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

    if (empty($post[$type . 'IdDel'])) {
        return $result;
    }

    $id = (string) $post[$type . 'IdDel'];
    if (isIdUniqueInTable($id, $typeTablePkColumn, $configTables[$typeTableName])) {
        return $result;
    }

    $child = makeBasicTarget($type, $id);
    $allParents = findAllParents($dbh, $child);
    if (!empty(assocArrayValues($allParents))) {
        $result['ok'] = false;
        $result['error'] = "Radering misslyckades då {$id} används!\nAnvänd Info-verktyget för att ta reda på var {$id} används.";
        return $result;
    }

    $historyBeforeConfig = targetConfig(toFullTarget($child, $configTables));
    $result['statements'][] = deleteIdSql($id, $typeTableName);
    $result['changedTarget'] = $child;
    $result['history'] = array(
        'action' => 'delete',
        'before' => $historyBeforeConfig,
        'newId' => null
    );
    $result['postUpdates'] = array(
        'unsetSelected' => true
    );

    return $result;
}
