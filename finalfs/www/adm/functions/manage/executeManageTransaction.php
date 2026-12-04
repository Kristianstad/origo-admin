<?php

function executeManageTransaction(
    $dbh,
    array $commandResult,
    array &$post,
    array &$idPosts,
    array &$groupIdsArray,
    array &$infogroupIdsArray,
    array &$configTables,
    array $keywordCategorized,
    array &$categoriesByTable
): array {
    if (!$commandResult['ok']) {
        $errorAlert = $commandResult['error'] !== null ? buildErrorAlertJs($commandResult['error']) : '';
        return array(
            'ok' => false,
            'errorAlert' => $errorAlert,
            'failedUpdate' => $commandResult['failedUpdate']
        );
    }

    if (!$commandResult['alreadyCommitted'] && empty($commandResult['statements'])) {
        return array(
            'ok' => true,
            'errorAlert' => '',
            'failedUpdate' => null
        );
    }

    $command = (string) $commandResult['command'];
    $type = (string) $commandResult['type'];
    $typeTableName = (string) $commandResult['typeTableName'];
    $typeTablePkColumn = (string) $commandResult['typeTablePkColumn'];
    $changedTarget = $commandResult['changedTarget'];
    $idRenames = $commandResult['idRenames'];
    $history = $commandResult['history'];
    $usedInMapsOld = array();
    $historyConfigTables = null;

    if (!$commandResult['alreadyCommitted']) {
        if ($commandResult['trackAffectedMaps'] && $changedTarget !== null) {
            $usedInMapsOld = usedInMaps($dbh, $changedTarget);
        }

        $allOk = pg_query($dbh, 'BEGIN') !== false;
        if ($allOk) {
            foreach ($commandResult['statements'] as $statement) {
                if (pg_query_params($dbh, $statement['sql'], $statement['params']) === false) {
                    $allOk = false;
                    break;
                }
            }
        }
        if ($allOk && $history !== null && ($history['action'] === 'create' || $history['action'] === 'copy')) {
            $historyConfigTables = configTables($dbh);
            $newObjectTarget = makeBasicTarget($type, (string) $history['newId']);
            $newObjectConfig = targetConfig(toFullTarget($newObjectTarget, $historyConfigTables));
            $allOk = recordHistoryEdit($dbh, $newObjectTarget, $history['action'], $newObjectConfig, $newObjectConfig);
        }
        if ($allOk && $history !== null && $history['action'] === 'delete' && isset($history['before']) && $changedTarget !== null) {
            $allOk = recordHistoryEdit($dbh, $changedTarget, 'delete', $history['before'], null);
        }
        if ($allOk) {
            $allOk = pg_query($dbh, 'COMMIT') !== false;
        }

        if (!$allOk) {
            $dbError = trim((string) pg_last_error($dbh));
            pg_query($dbh, 'ROLLBACK');

            $typeSwe = toSwedish($type);
            $actionLabels = array(
                'create' => 'skapa',
                'copy' => 'kopiera',
                'update' => 'spara ändringar för',
                'delete' => 'radera',
                'operation' => 'uppdatera koppling för'
            );
            $actionLabel = $actionLabels[$command] ?? 'spara';
            $errorMessage = "Kunde inte {$actionLabel} {$typeSwe}. Inga ändringar sparades i databasen.";
            if ($dbError !== '') {
                $errorMessage .= "\n\nDatabasfel:\n" . $dbError;
            }

            $failedUpdate = null;
            if (!empty($commandResult['updatePosts'])) {
                $failedValues = array();
                foreach ($commandResult['updatePosts'] as $key => $value) {
                    $failedValues[lcfirst(substr($key, 6))] = $value;
                }
                $failedUpdate = array(
                    'type' => $type,
                    'id' => $changedTarget !== null ? targetId($changedTarget) : ($post[$type . 'Id'] ?? ''),
                    'values' => $failedValues
                );
            }

            return array(
                'ok' => false,
                'errorAlert' => buildErrorAlertJs($errorMessage),
                'failedUpdate' => $failedUpdate
            );
        }
    }

    $postUpdates = $commandResult['postUpdates'];
    if (!empty($postUpdates['unsetSelected'])) {
        unset($post[$type . 'Id'], $idPosts[$type . 'Id']);
    }

    $configTables = ($historyConfigTables !== null) ? $historyConfigTables : configTables($dbh);
    searchConfigTableChanged($dbh, $typeTableName, $idRenames);
    restrictedCacheTableChanged($dbh, $typeTableName);

    $updatedTarget = $changedTarget;
    if (!empty($idRenames)) {
        $renamedId = (string) $idRenames[0][2];
        $updatedTarget = makeBasicTarget($type, $renamedId);
        $post = postWithRenamedIds($post, $idRenames);
        $idPosts = idPosts($post);
        $groupIdsArray = postedIdList($post, 'groupIds');
        $infogroupIdsArray = postedIdList($post, 'infogroupIds');
    }

    if (isset($postUpdates['selectId'])) {
        $post[$type . 'Id'] = $postUpdates['selectId'];
        $idPosts = idPosts($post);
        $groupIdsArray = postedIdList($post, 'groupIds');
        $infogroupIdsArray = postedIdList($post, 'infogroupIds');
    }

    if ($commandResult['refreshCategories'] && in_array($typeTableName, $keywordCategorized, true)) {
        $categoriesByTable[$typeTableName] = categories($configTables[$typeTableName], $typeTablePkColumn);
    }

    $affectedMaps = $commandResult['affectedMaps'];
    if ($commandResult['trackAffectedMaps'] && $updatedTarget !== null) {
        $usedInMapsNew = usedInMaps($dbh, $updatedTarget);
        $affectedMaps = array_unique(array_merge($affectedMaps, $usedInMapsOld, $usedInMapsNew));
    }
    if (!empty($affectedMaps)) {
        markMapsChanged($dbh, $affectedMaps);
        $configTables = configTables($dbh);
    }

    if ($history !== null && $history['action'] === 'update' && isset($history['before']) && $changedTarget !== null && $updatedTarget !== null) {
        $historyAfterConfig = targetConfig(toFullTarget($updatedTarget, $configTables));
        recordHistoryEdit($dbh, $changedTarget, 'update', $history['before'], $historyAfterConfig);
    }

    $errorAlert = $commandResult['notice'] !== null ? buildErrorAlertJs($commandResult['notice']) : '';
    return array(
        'ok' => true,
        'errorAlert' => $errorAlert,
        'failedUpdate' => null
    );
}
