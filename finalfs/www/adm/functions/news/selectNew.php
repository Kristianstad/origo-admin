<?php

function selectNew($userNews, $newId): ?array
{
    foreach ($userNews as $row)
    {
        if ($row['new_id'] == $newId)
        {
            return $row;
        }
    }
    return null;
}
