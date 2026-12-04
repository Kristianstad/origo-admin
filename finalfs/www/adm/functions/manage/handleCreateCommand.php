<?php

function handleCreateCommand(string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array
{
    $result = array(
        'ok' => true,
        'command' => 'create',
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

    if (empty($post[$type . 'IdNew'])) {
        return $result;
    }

    $id = (string) $post[$type . 'IdNew'];
    if (isIdUniqueInTable($id, $typeTablePkColumn, $configTables[$typeTableName])) {
        $result['statements'][] = insertIdSql($id, $typeTableName);
        $result['changedTarget'] = makeBasicTarget($type, $id);
        $result['history'] = array(
            'action' => 'create',
            'before' => null,
            'newId' => $id
        );
    }

    return $result;
}
