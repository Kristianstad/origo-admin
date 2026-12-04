<?php
declare(strict_types=1);

    function pgCoordsToText($pgCoords)
    {
        $pgCoords = (string) ($pgCoords ?? '');
        return str_replace('(', '', str_replace(')', '', $pgCoords));
    }
