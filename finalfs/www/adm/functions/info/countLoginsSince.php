<?php
declare(strict_types=1);

/**
 * @param array<int, int> $loginDayTimestamps
 */
function countLoginsSince(array $loginDayTimestamps, int $fromTimestamp, int $toTimestamp): int
{
    $count = 0;
    foreach ($loginDayTimestamps as $timestamp) {
        if ($timestamp >= $fromTimestamp && $timestamp <= $toTimestamp) {
            $count++;
        }
    }
    return $count;
}
