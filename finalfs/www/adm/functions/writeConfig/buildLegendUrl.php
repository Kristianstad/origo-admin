<?php
declare(strict_types=1);

// Builds a QGIS Server GetLegendGraphic URL with preserved visual parameters for icon or extended legend variants.
function buildLegendUrl(string $baseUrl, string $project, string $layerName, string $variant = 'icon'): string
{
    $separator = (strpos($baseUrl, '?') === false) ? '?' : '&';

    if ($variant === 'icon') {
        $query = 'SERVICE=WMS&REQUEST=GetLegendGraphic&DPI=96&FORMAT=image/png&ICONLABELSPACE=0&LAYERTITLE=TRUE&RULELABEL=FALSE&ITEMFONTSIZE=1&TRANSPARENT=TRUE&BOXSPACE=1.8&SYMBOLWIDTH=6&SYMBOLHEIGHT=6&LAYERSPACE=5&LAYERTITLESPACE=-6&LAYERFONTSIZE=0.5&LAYERFONTCOLOR=%23FFFFFF&LAYERS=' . $layerName;
    } elseif ($variant === 'extended_72') {
        $query = 'SERVICE=WMS&REQUEST=GetLegendGraphic&DPI=72&FORMAT=image/png&ICONLABELSPACE=3&LAYERTITLE=TRUE&RULELABEL=TRUE&TRANSPARENT=TRUE&BOXSPACE=1&SYMBOLWIDTH=6&SYMBOLHEIGHT=4&SYMBOLSPACE=3&LAYERSPACE=5&LAYERTITLESPACE=-5.3&LAYERFONTSIZE=0.5&LAYERFONTCOLOR=%23FFFFFF&LAYERS=' . $layerName;
    } elseif ($variant === 'extended_96') {
        $query = 'SERVICE=WMS&REQUEST=GetLegendGraphic&DPI=96&FORMAT=image/png&ICONLABELSPACE=3&LAYERTITLE=TRUE&RULELABEL=TRUE&TRANSPARENT=TRUE&BOXSPACE=1&SYMBOLWIDTH=6&SYMBOLHEIGHT=4&SYMBOLSPACE=3&LAYERSPACE=5&LAYERTITLESPACE=-5.3&LAYERFONTSIZE=0.5&LAYERFONTCOLOR=%23FFFFFF&LAYERS=' . $layerName;
    } else {
        throw new InvalidArgumentException("Unknown legend URL variant: {$variant}");
    }

    return $baseUrl . '/' . $project . $separator . $query;
}
