<?php
declare(strict_types=1);

function toPgArrayLiteral(array $items): string
{
    $escaped=array();
    foreach ($items as $item)
    {
        $item=(string) $item;
        $escaped[]='"'.str_replace(array('\\', '"'), array('\\\\', '\\"'), $item).'"';
    }
    return '{'.implode(',', $escaped).'}';
}
