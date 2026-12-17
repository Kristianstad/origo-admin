<?php

function toSwedish($engStr)
{
    $swedishDic = configValue('swedishDic');
    if (isset($swedishDic[$engStr]))
    {
        return $swedishDic[$engStr];
    }
    else
    {
        return $engStr;
    }
}
