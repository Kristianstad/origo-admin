<?php

function dispatchManageCommand($dbh, string $postButton, array $post, array $configTables): array
{
    $type = substr($postButton, 0, -6);
    $typeTableName = typeTableName($type);
    $typeTablePkColumn = pkColumnOfTable($typeTableName);
    $command = (string) ($post[$postButton] ?? '');

    switch ($command) {
        case 'create':
            return handleCreateCommand($type, $typeTableName, $typeTablePkColumn, $post, $configTables);
        case 'copy':
            return handleCopyCommand($type, $typeTableName, $typeTablePkColumn, $post, $configTables);
        case 'update':
            return handleUpdateCommand($type, $typeTableName, $typeTablePkColumn, $post, $configTables);
        case 'delete':
            return handleDeleteCommand($dbh, $type, $typeTableName, $typeTablePkColumn, $post, $configTables);
        case 'operation':
            return handleOperationCommand($type, $typeTableName, $typeTablePkColumn, $post, $configTables);
        case 'undo':
        case 'redo':
            return handleHistoryCommand($dbh, $command, $type, $typeTableName, $typeTablePkColumn, $post);
        case 'restore':
            return handleRestoreCommand($dbh, $type, $typeTableName, $typeTablePkColumn, $post);
        default:
            return array(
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
                'refreshCategories' => false,
                'history' => null,
                'failedUpdate' => null,
                'updatePosts' => array(),
                'postUpdates' => array(),
                'alreadyCommitted' => false
            );
    }
}
