<?php
declare(strict_types=1);

function invalidTarget(string $functionName): never
{
    die($functionName.'() failed! Invalid target.');
}
