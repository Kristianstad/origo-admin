<?php

function handleRestoreCommand($dbh, string $type, string $typeTableName, string $typeTablePkColumn, array $post): array
{
    $result = array(
        'ok' => true,
        'command' => 'restore',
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
        'refreshCategories' => false,
        'history' => null,
        'failedUpdate' => null,
        'updatePosts' => array(),
        'postUpdates' => array(),
        'alreadyCommitted' => true
    );

    if ($type !== 'edit' || empty($post['restoreEditId'])) {
        $result['alreadyCommitted'] = false;
        return $result;
    }

    $restoreResult = restoreDeletedEdit($dbh, $post['restoreEditId']);
    if (!$restoreResult['ok']) {
        $result['ok'] = false;
        $result['alreadyCommitted'] = false;
        $result['error'] = (string) $restoreResult['error'];
        return $result;
    }

    $result['typeTableName'] = targetTable($restoreResult['target']);
    $result['changedTarget'] = $restoreResult['target'];
    $result['notice'] = 'Objektet har återställts.';

    return $result;
}
