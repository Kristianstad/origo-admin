<?php

// Prints QGIS project metadata for a source target when its service is of type qgis.
function printSourceDetails($dbh, string $configSchema, array $sourceFullTarget, string $sourceId): void
{
    $serviceId = (string) targetConfigParam($sourceFullTarget, 'service');
    $services = allFromTable($dbh, $configSchema, 'services');
    $serviceTarget = makeBasicTarget('service', $serviceId);
    $serviceConfig = arrayColumnSearch(targetId($serviceTarget), targetIdColumn($serviceTarget), $services);
    $serviceFullTarget = makeFullTarget('service', $serviceConfig);
    $serviceType = (string) targetConfigParam($serviceFullTarget, 'type');

    if (strtolower($serviceType) === 'qgis') {
        $qgsXml = loadSourceQgsXml($serviceId, $sourceId);
        if ($qgsXml !== null) {
            echo "<b>Qgis-version: </b>" . $qgsXml['version'] . "<br>";
            echo "<b>Senast uppdaterad: </b>" . $qgsXml['saveDateTime'] . ", " . $qgsXml['saveUserFull'] . "<br>";
        }
    }
}
