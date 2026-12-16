<?php
declare(strict_types=1);

// Returns the cache TTL in seconds from $_GET['ttl'] when valid, otherwise $defaultTtl.
function grouplayerfixCacheTtl(int $defaultTtl = 600): int
{
    if (isset($_GET['ttl']) && is_numeric($_GET['ttl']) && $_GET['ttl'] > 0) {
        return (int) $_GET['ttl'];
    }
    return $defaultTtl;
}
