<?php
declare(strict_types=1);

// Loads a QGIS project (.qgs) XML for a source from /services/<service>/<project>.qgs.
function loadSourceQgsXml(string $serviceId, string $sourceId, ?string &$qgsPath = null): ?SimpleXMLElement
{
    $projectName = explode('#', $sourceId, 2)[0];
    $qgsPath = '/services/' . $serviceId . '/' . $projectName . '.qgs';
    $xml = @simplexml_load_file($qgsPath);
    return $xml instanceof SimpleXMLElement ? $xml : null;
}
