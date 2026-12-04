<?php
declare(strict_types=1);

    // Takes an assocciative array and returns a numeric array containing all the values.
    function assocArrayValues($assocArray)
    {
        array_walk_recursive($assocArray, function($value, $key) use (&$values) {
            $values[]=$value;
        }, $values=array());
        return $values;
    }
