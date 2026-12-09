<?php

// Helper function: Get all layer names under a group (recursive, namespace-safe)
function getLayerNamesInGroup($xml, $groupName) {
    $layerNames = [];

    // Namespace-safe search for Layer with matching Name
    $layers = $xml->xpath("//*[local-name()='Layer' and *[local-name()='Name' and normalize-space(text()) = '$groupName']]");
    if (empty($layers)) {
        return $layerNames;
    }

    $groupLayer = $layers[0];

    // If no child Layers → not a group
    $childLayers = $groupLayer->xpath("*[local-name()='Layer']");
    if (empty($childLayers)) {
        return $layerNames;
    }

    // Recursively collect underlying layers
    foreach ($childLayers as $childLayer) {
        $childNameNode = $childLayer->xpath("*[local-name()='Name']");
        if (empty($childNameNode)) {
            continue;
        }

        $childName = trim((string)$childNameNode[0]);

        if ($childName === '') {
            continue;  // GROK: Guards against empty names
        }

        // Recurse if the child is itself a group (has its own Layer children)
        $grandChildren = $childLayer->xpath("*[local-name()='Layer']");
        if (!empty($grandChildren)) {
            $layerNames = array_merge($layerNames, getLayerNamesInGroup($xml, $childName));
        } else {
            $layerNames[] = $childName;
        }
    }

    return array_unique($layerNames);  // GROK: Avoid duplicates if possible
}
