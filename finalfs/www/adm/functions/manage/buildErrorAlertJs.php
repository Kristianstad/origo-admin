<?php

function buildErrorAlertJs(string $message): string
{
    return 'window.onload=function(){alert(' . jsonForInlineJs($message) . ');}' . "\n";
}
