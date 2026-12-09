<?php
declare(strict_types=1);

// Builds the fallback URL for the "Öppna karta" button when a map's url field is empty.
function buildDefaultMapUrl(string $mapId, ?string $template = null): string
{
    if ($template === null)
    {
        require('./constants/defaultMapUrl.php');
        $template = $defaultMapUrl;
    }
    $encodedMapId = str_replace('#', '%23', $mapId);
    return str_replace('{map}', $encodedMapId, $template);
}
