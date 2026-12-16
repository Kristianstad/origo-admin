<?php
declare(strict_types=1);

// Writes a grouplayerfix cache file atomically into origo-cache.
function grouplayerfixCacheWrite(string $fileName, string $contents): bool
{
    return cacheWriteFile(cacheStorageDir() . $fileName, $contents);
}
