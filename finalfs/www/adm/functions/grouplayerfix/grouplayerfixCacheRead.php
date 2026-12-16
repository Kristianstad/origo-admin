<?php
declare(strict_types=1);

// Reads a cached grouplayerfix file from origo-cache if it exists and is newer than $ttl seconds.
function grouplayerfixCacheRead(string $fileName, int $ttl): ?string
{
    $path = cacheStorageDir() . $fileName;
    clearstatcache(true, $path);
    $mtime = @filemtime($path);
    if ($mtime === false || (time() - $mtime) >= $ttl) {
        return null;
    }
    $content = @file_get_contents($path);
    return $content === false ? null : $content;
}
