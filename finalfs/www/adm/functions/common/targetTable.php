<?php
declare(strict_types=1);

    function targetTable($target)
    {
        if (isTarget($target))
        {
            return typeTableName(array_key_first($target));
        }
        else
        {
            invalidTarget(__FUNCTION__);
        }
    }
