<?php

function prepareUpdatePosts(string $type, string $id, array $post, array $config, array $configTables): array
{
    if (($type === 'layer' || $type === 'group') && isset($post['updateAbstract'])) {
        $post['updateAbstract'] = str_replace(array("\r\n", "\r", "\n"), '<br>', $post['updateAbstract']);
    }

    $updatePosts = updatePosts($post);

    if ($type === 'layer' || $type === 'source') {
        if ($type === 'layer') {
            $layerName = explode('#', $id)[0];
            $sourceConfig = arrayColumnSearch($config['source'], 'source_id', $configTables['sources']);
        } else {
            $layerName = null;
            $sourceConfig = $config;
        }
        $service = is_array($sourceConfig) && isset($sourceConfig['service'])
            ? arrayColumnSearch($sourceConfig['service'], 'service_id', $configTables['services'])
            : null;
        $serviceType = is_array($service) ? ($service['type'] ?? '') : '';
        if (strtolower((string) $serviceType) === 'qgis' && is_array($sourceConfig)) {
            $qgsXml = simplexml_load_file('/services/' . $sourceConfig['service'] . '/' . explode('#', $sourceConfig['source_id'])[0] . '.qgs');
            if (!empty($qgsXml)) {
                if ($type === 'source') {
                    $saveDateTime = substr((string) $qgsXml['saveDateTime'], 0, 10);
                    if ($saveDateTime !== '') {
                        $updatePosts['updateUpdated'] = $saveDateTime;
                    }
                    $softVersion = strstr((string) $qgsXml['version'], '-', true);
                    if ($softVersion !== false && $softVersion !== '') {
                        $updatePosts['updateSoftversion'] = $softVersion;
                    }
                }
                $qgsTables = tablesFromQgsXml($qgsXml, $layerName);
                if (!empty($qgsTables)) {
                    $updatePosts['updateTables'] = implode(',', $qgsTables);
                }
            }
        }
    }

    return $updatePosts;
}
