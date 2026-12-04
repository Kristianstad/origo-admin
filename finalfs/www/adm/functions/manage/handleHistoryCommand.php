<?php

function handleHistoryCommand($dbh, string $command, string $type, string $typeTableName, string $typeTablePkColumn, array $post): array
{
    $result = array(
        'ok' => true,
        'command' => $command,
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
        'alreadyCommitted' => true
    );

    if (empty($post['target_key'])) {
        $result['alreadyCommitted'] = false;
        return $result;
    }

    $historyTarget = makeBasicTarget($type, (string) ($post['target_id'] ?? $post['target_key']));
    $usedInMapsOld = usedInMaps($dbh, $historyTarget);
    $historyResult = applyHistoryNavigation($dbh, $post['target_key'], $command);
    if (!$historyResult['ok']) {
        $result['ok'] = false;
        $result['alreadyCommitted'] = false;
        $result['error'] = (string) $historyResult['error'];
        return $result;
    }

    $newTarget = makeBasicTarget($type, (string) $historyResult['target_id']);
    $usedInMapsNew = usedInMaps($dbh, $newTarget);

    $result['changedTarget'] = $newTarget;
    $result['idRenames'] = $historyResult['renames'];
    $result['affectedMaps'] = array_unique(array_merge($usedInMapsOld, $usedInMapsNew));
    $result['postUpdates'] = array(
        'selectId' => (string) $historyResult['target_id']
    );

    return $result;
}
