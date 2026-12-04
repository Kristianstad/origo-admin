<?php
declare(strict_types=1);

    function pgArrayToText($pgArray)
    {
        $pgArray = (string) ($pgArray ?? '');
        return str_replace('{', '', str_replace('}', '', $pgArray));
    }
