<?php

function resolveSelectedTarget(string $type, string $id, array $configTables, ?array $failedUpdate, bool &$formChanged): array
{
    if (
        $failedUpdate !== null
        && ($failedUpdate['type'] ?? null) === $type
        && (!isset($failedUpdate['id']) || (string) $failedUpdate['id'] === $id)
    ) {
        $formChanged = true;
        return makeFullTarget($type, $failedUpdate['values']);
    }

    return toFullTarget(makeBasicTarget($type, $id), $configTables);
}
