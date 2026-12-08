<?php

function historyStateForTarget($dbh, $target)
{
    // pg_connect() returns a PgSql\Connection object since PHP 8.1, not a resource
    if (!isTarget($target) || !(is_resource($dbh) || $dbh instanceof \PgSql\Connection))
    {
        return array('undo' => false, 'redo' => false, 'current_edit_id' => null, 'edits' => array());
    }
    $targetTable = targetTable($target);
    $targetId = targetId($target);
    $targetKey = objectHistoryKey($target);
    $identityResult = pg_query_params($dbh, "SELECT target_key FROM map_configs.object_identity WHERE target_table = $1 AND target_id = $2", array($targetTable, $targetId));
    if ($identityResult !== false && pg_num_rows($identityResult) > 0)
    {
        $targetKey = pg_fetch_result($identityResult, 0, 'target_key');
    }
    $loaded = pg_query_params($dbh, "SELECT current_edit_id FROM map_configs.edit_cursor WHERE target_key = $1", array($targetKey));
    $currentEditId = null;
    if ($loaded !== false && pg_num_rows($loaded) > 0)
    {
        $currentEditId = pg_fetch_result($loaded, 0, 0);
    }
    $result = pg_query_params($dbh, "SELECT edit_id, date, action, before_data, after_data FROM map_configs.edits WHERE target_key = $1 AND action NOT IN ('delete', 'restored') AND edit_id >= COALESCE((SELECT MAX(edit_id) FROM map_configs.edits WHERE target_key = $1 AND action IN ('baseline', 'create', 'copy', 'restore')), 0) ORDER BY edit_id ASC", array($targetKey));
    $edits = array();
    if ($result !== false)
    {
        while ($row = pg_fetch_assoc($result))
        {
            if (isset($row['before_data']) && is_string($row['before_data']))
            {
                $row['before_data'] = json_decode($row['before_data'], true);
            }
            if (isset($row['after_data']) && is_string($row['after_data']))
            {
                $row['after_data'] = json_decode($row['after_data'], true);
            }
            $edits[] = $row;
        }
    }
    $index = null;
    if ($currentEditId !== null)
    {
        foreach ($edits as $i => $edit)
        {
            if ($edit['edit_id'] == $currentEditId)
            {
                $index = $i;
                break;
            }
        }
    }
    if ($currentEditId === null && !empty($edits))
    {
        $index = -1;
    }
    elseif ($index === null && !empty($edits))
    {
        $index = count($edits) - 1;
    }
    $undo = ($index !== null && $index > 0) || ($index === 0 && ($edits[0]['action'] ?? null) === 'update');
    $redo = ($index !== null && $index < count($edits) - 1);
    return array(
        'undo' => $undo,
        'redo' => $redo,
        'current_edit_id' => $currentEditId,
        'edits' => $edits,
        'index' => $index,
        'target_key' => $targetKey,
    );
}
