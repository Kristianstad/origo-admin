<?php
declare(strict_types=1);

    function isFullTarget($target)
    {
        return isTarget($target) && is_array($target[array_key_first($target)]);
    }
