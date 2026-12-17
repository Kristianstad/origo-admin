<?php
/*
restrictedLayer.php
 ├─ explicit require_once for needed files in ./functions/common
 ├─ includeDirectory("./functions/restrictedLayer")
 ├─ readAndCloseSession()                    [common]
 ├─ restrictedCacheLoad()                    [common] → reads or builds the restricted layer cache
 ├─ (if authMethod === 'ldap') initUserLdap()   → opens its own database connection when $dbh is missing
 ├─ parses QUERY_STRING manually (replaces '&?' and '?' with '&' to handle Origo's URL format)
 ├─ builds $call = URL to the underlying map service (restrictedServiceUrl + path + querystring)
 ├─ extracts requested layer names from LAYERS/LAYER/TYPENAME parameters
 ├─ determines whether the request is "unrestricted" (GetCapabilities, or none of the requested layers are protected)
 │
 ├─ IF unrestricted:
 │    └─ fetchWithStatus($call, ...)  [restrictedLayer] → fetches and returns the response unchanged
 │
 └─ IF restricted:
      ├─ authorizationNamesFilter($callLayers, $restrictedLayers)  [restrictedLayer]
      │    └─ authorizationFilter($layerNames, $restrictedLayers)  [restrictedLayer]
      │         └─ userAuthorized($_SESSION['user'], $restrictedLayer)  [restrictedLayer]
      ├─ IF all requested layers are authorized → fetchWithStatus(...) as above
      ├─ IF GetLegendGraphic → returns a "lock" image instead of the real legend
      ├─ IF GetMap → returns an empty/transparent image instead of map data
      ├─ IF GetFeatureInfo → returns an empty GeoJSON FeatureCollection
      └─ otherwise → finishError500('saknar rättigheter')  [restrictedLayer]
*/

    // Tell browsers to not cache response
    header("Cache-Control: must-revalidate, max-age=0, s-maxage=0, no-cache, no-store");
	
    // Expose specific functions
    require_once("./functions/includeDirectory.php");
    require_once("./functions/common/allFromTable.php");
    require_once("./functions/common/arrayColumnSearch.php");
    require_once("./functions/common/cacheLock.php");
    require_once("./functions/common/cacheStorageDir.php");
    require_once("./functions/common/cacheUnlock.php");
    require_once("./functions/common/cacheWriteFile.php");
    require_once("./functions/common/configTableNames.php");
    require_once("./functions/common/configTables.php");
    require_once("./functions/common/configValue.php");
    require_once("./functions/common/dbh.php");
    require_once("./functions/common/pgArrayToPhp.php");
    require_once("./functions/common/pkColumnOfTable.php");
    require_once("./functions/common/readAndCloseSession.php");
    require_once("./functions/common/restrictedCacheLoad.php");
    require_once("./functions/common/restrictedCacheRefresh.php");
    require_once("./functions/common/restrictedLayersFromConfig.php");
    require_once("./functions/common/sqlQueryError.php");
    require_once("./functions/common/tableType.php");

    // Expose all functions in given folders
    includeDirectory("./functions/restrictedLayer");
	
    $authMethod = configValue('authMethod');
    readAndCloseSession();
    $restrictedLayers=restrictedCacheLoad();
    if ($restrictedLayers === null)
    {
        http_response_code(503);
        exit('Restricted layer permissions are temporarily unavailable.');
    }
    if ($authMethod === 'ldap')
    {
        require_once("./functions/common/clearAuthSession.php");
        require_once("./functions/common/ensureSessionWritable.php");
        require_once("./functions/common/getCookieOptions.php");
        require_once("./functions/common/initUserLdap.php");
        initUserLdap();
    }
    //ini_set('output_buffering', 'off');
    if (isset($_SERVER['QUERY_STRING']))
    {
        $_SERVER['QUERY_STRING']=str_replace('&?', '&', $_SERVER['QUERY_STRING']);
        $_SERVER['QUERY_STRING']=str_replace('?', '&', $_SERVER['QUERY_STRING']);
        parse_str($_SERVER['QUERY_STRING'], $queryarray);
        $queryarray=array_change_key_case($queryarray, CASE_UPPER);
        $queryarray += array('SERVICE' => '', 'REQUEST' => '');
        $path = $queryarray['PATH'] ?? '';
        unset($queryarray['PATH']);
        $restrictedServiceUrl = configValue('restrictedServiceUrl');
        $call=$restrictedServiceUrl.$path."?".$_SERVER['QUERY_STRING'];
        if ($queryarray['REQUEST'] === 'GetCapabilities' || (!isset($queryarray['FORMAT']) && !isset($queryarray['INFO_FORMAT']) && strtolower($queryarray['OUTPUTFORMAT'] ?? '') === 'geojson'))
        {
            header('Content-Type: text/xml; charset=utf-8');
        }
        elseif (isset($queryarray['INFO_FORMAT']))
        {
            header('Content-Type: '.$queryarray['INFO_FORMAT']);
        }
        elseif (isset($queryarray['FORMAT']))
        {
            header('Content-Type: '.$queryarray['FORMAT']);
        }
        else
        {
            header('Content-Type: text/xml; charset=utf-8');
        }
        if (isset($queryarray['LAYERS']))
        {
            $callLayers=explode(',', $queryarray['LAYERS']);
        }
        else
        {
            $callLayers=array();
        }
        if (isset($queryarray['LAYER']))
        {
            $callLayers=array_merge($callLayers, explode(',', $queryarray['LAYER']));
        }
        if (isset($queryarray['TYPENAME']))
        {
            $callLayers=array_merge($callLayers, explode(',', $queryarray['TYPENAME']));
        }
        $unrestricted = false;
        //if (stripos($queryarray['SERVICE'], 'wms') !== false && stripos($queryarray['REQUEST'], 'getmap') === false && stripos($queryarray['REQUEST'], 'getfeatureinfo') === false && stripos($queryarray['REQUEST'], 'getlegendgraphic') === false)
        if (stripos($queryarray['SERVICE'], 'wms') !== false && stripos($queryarray['REQUEST'], 'getcapabilities') !== false)
        {
            $unrestricted = true;
        }
        elseif (count($callLayers) === count(array_diff($callLayers, array_column($restrictedLayers, 'name'))))
        {
            $unrestricted = true;
        }
        $headers=array("Connection: close");
        if (!empty($queryarray['TTL']))
        {
            $headers[]="ttl: ".$queryarray['TTL'];
        }
        if ($unrestricted)
        {
            $opts=array('http'=>array('protocol_version'=>1.1, 'method'=>"GET",'header'=>$headers, 'ignore_errors'=>true));
            $context=stream_context_create($opts);
            $result=fetchWithStatus($call, $context);
            if ($result['status'] > 0)
            {
                http_response_code($result['status']);
            }
            echo $result['content'];
        }
        else
        {
            header('Restricted: 1');
            if (empty(array_diff($callLayers, authorizationNamesFilter($callLayers, $restrictedLayers))))
            {
                $opts=array('http'=>array('protocol_version'=>1.1, 'method'=>"GET",'header'=>$headers, 'ignore_errors'=>true));
                $context=stream_context_create($opts);
                $result=fetchWithStatus($call, $context);
                if ($result['status'] > 0)
                {
                    http_response_code($result['status']);
                }
                echo $result['content'];
            }
            elseif ($queryarray['REQUEST'] === 'GetLegendGraphic')
            {
                $lockPng=file_get_contents('../img/png/lock_yellow.png');
                echo $lockPng;
            }
            elseif ($queryarray['REQUEST'] === 'GetMap')
            {
                $emptyPng=file_get_contents('../img/png/empty.png');
                echo $emptyPng;
            }
            elseif ($queryarray['REQUEST'] === 'GetFeatureInfo')
            {
                header('Content-Type: application/json; charset=utf-8');
                echo '{"features":[],"type":"FeatureCollection"}';
            }
            else
            {
                finishError500('saknar rättigheter');
            }
        }
    }
