<?php
declare(strict_types=1);
// Dependency-free unit tests for pure helper functions in finalfs/www/adm/functions/.
// Requires neither PostgreSQL, Docker, nor Composer.
//
// Usage:
//   php tests/unit.php

$repoRoot = dirname(__DIR__);
$admDir = $repoRoot . '/finalfs/www/adm';
chdir($admDir);

require_once $admDir . '/functions/includeDirectory.php';
includeDirectory($admDir . '/functions/common');
require_once $admDir . '/functions/manage/buildDefaultMapUrl.php';
require_once $admDir . '/functions/manage/buildErrorAlertJs.php';
require_once $admDir . '/functions/writeConfig/pgBoolToText.php';
require_once $admDir . '/functions/writeConfig/pgBoxToText.php';
require_once $admDir . '/functions/writeConfig/pgCoordsToText.php';
require_once $admDir . '/functions/writeConfig/pgArrayToText.php';
require_once $admDir . '/functions/writeConfig/buildLegendUrl.php';
require_once $admDir . '/functions/writeConfig/renderAssetTags.php';
require_once $admDir . '/functions/forwardauth/isSafeReturnTo.php';
require_once $admDir . '/functions/authorization/isSafeReturnUrl.php';
require_once $admDir . '/functions/authorization/newsIframeSrc.php';
require_once $admDir . '/functions/mapstate/validateMapStateId.php';
require_once $admDir . '/functions/export/exportBoundingBox.php';
require_once $admDir . '/functions/news/userNews.php';
require_once $admDir . '/functions/news/selectNew.php';
require_once $admDir . '/functions/news/testUnread.php';
require_once $admDir . '/functions/grouplayerfix/grouplayerfixCacheRead.php';
require_once $admDir . '/functions/grouplayerfix/grouplayerfixCacheTtl.php';
require_once $admDir . '/functions/grouplayerfix/grouplayerfixCacheWrite.php';

$passed = 0;
$failed = 0;

function assertUnit(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL: {$label}\n");
}

function assertSameUnit(mixed $expected, mixed $actual, string $label): void
{
    if ($expected === $actual) {
        assertUnit(true, $label);
        return;
    }
    global $failed;
    $failed++;
    fwrite(
        STDERR,
        "FAIL: {$label}\n  förväntat: " . var_export($expected, true) . "\n  faktiskt:  " . var_export($actual, true) . "\n"
    );
}

// === Target primitives ===
$basic = makeBasicTarget('layer', 'vagar#1');
assertUnit(isTarget($basic), 'makeBasicTarget skapar ett giltigt target');
assertUnit(isBasicTarget($basic), 'isBasicTarget känner igen basic target');
assertUnit(!isFullTarget($basic), 'isFullTarget returnerar false för basic target');
assertSameUnit('layer', targetType($basic), 'targetType returnerar typ');
assertSameUnit('vagar#1', targetId($basic), 'targetId returnerar id för basic target');
assertSameUnit('layers', targetTable($basic), 'targetTable mappar layer till layers');

$full = makeFullTarget('layer', array('layer_id' => 'vagar#1', 'title' => 'Vägar'));
assertUnit(isTarget($full), 'makeFullTarget skapar ett giltigt target');
assertUnit(isFullTarget($full), 'isFullTarget känner igen full target');
assertUnit(!isBasicTarget($full), 'isBasicTarget returnerar false för full target');
assertSameUnit('vagar#1', targetId($full), 'targetId returnerar id för full target');
assertSameUnit('Vägar', targetConfigParam($full, 'title'), 'targetConfigParam läser konfigurationsfält');
$updatedFull = $full;
setTargetConfigParam($updatedFull, 'title', 'Nya vägar');
assertSameUnit('Nya vägar', targetConfigParam($updatedFull, 'title'), 'setTargetConfigParam uppdaterar fält');
assertSameUnit($basic, toBasicTarget($full), 'toBasicTarget konverterar full target till basic target');

// === PostgreSQL conversion ===
assertSameUnit(array(), pgArrayToPhp(null), 'pgArrayToPhp(null) ger tom array');
assertSameUnit(array(), pgArrayToPhp('{}'), 'pgArrayToPhp("{}") ger tom array');
assertSameUnit(array('a', 'b', 'c'), pgArrayToPhp('{a,b,c}'), 'pgArrayToPhp tolkar enkel array');
assertSameUnit(array('a,1', 'b"2'), pgArrayToPhp('{"a,1","b\\"2"}'), 'pgArrayToPhp tolkar citerade strängar med kommatecken och citattecken');
assertSameUnit('{}', toPgArrayLiteral(array()), 'toPgArrayLiteral tom array');
assertSameUnit('{"a","b\\"c","d\\\\e"}', toPgArrayLiteral(array('a', 'b"c', 'd\\e')), 'toPgArrayLiteral escapear citattecken och backslash');
assertSameUnit('true', pgBoolToText('t'), 'pgBoolToText("t") ger "true"');
assertSameUnit('false', pgBoolToText('f'), 'pgBoolToText("f") ger "false"');
assertSameUnit('10,20,30,40', pgBoxToText('(10,20),(30,40)'), 'pgBoxToText behåller ordning när x1 <= x2');
assertSameUnit('10,20,30,40', pgBoxToText('(30,40),(10,20)'), 'pgBoxToText vänder ordning när x1 > x2');
assertSameUnit('10,20', pgCoordsToText('(10,20)'), 'pgCoordsToText tar bort parenteser');
assertSameUnit('a,b', pgArrayToText('{a,b}'), 'pgArrayToText tar bort klammerparenteser');

// === Security, CORS, and escaping ===
assertUnit(isHostInDomain('example.com', 'example.com'), 'isHostInDomain matchar exakt domän');
assertUnit(isHostInDomain('kartor.example.com', 'example.com'), 'isHostInDomain matchar underdomän');
assertUnit(isHostInDomain('KARTOR.EXAMPLE.COM', '.example.com.'), 'isHostInDomain är skiftlägesokänslig och trimmar punkter');
assertUnit(!isHostInDomain('evil-example.com', 'example.com'), 'isHostInDomain avvisar suffix-spoofing');
assertUnit(!isHostInDomain('example.com', ''), 'isHostInDomain avvisar tom domän');

assertUnit(isOriginAllowed('', array('https://kartor.example.com')), 'isOriginAllowed tillåter tomt ursprung (same-origin)');
assertUnit(isOriginAllowed('https://anything.test', array('*')), 'isOriginAllowed tillåter allt vid wildcard *');
assertUnit(isOriginAllowed('https://kartor.example.com/', array('https://kartor.example.com')), 'isOriginAllowed matchar exakt ursprung med avslutande snedstreck');
assertUnit(!isOriginAllowed('http://kartor.example.com', array('https://kartor.example.com')), 'isOriginAllowed avvisar fel protokoll vid exakt match');
assertUnit(isOriginAllowed('https://sub.example.com', array('https://*.example.com')), 'isOriginAllowed matchar underdomän med protokoll-wildcard');
assertUnit(isOriginAllowed('https://example.com', array('https://*.example.com')), 'isOriginAllowed matchar toppdomän med protokoll-wildcard');
assertUnit(!isOriginAllowed('http://sub.example.com', array('https://*.example.com')), 'isOriginAllowed avvisar http mot https-wildcard');
assertUnit(isOriginAllowed('http://sub.example.com', array('*.example.com')), 'isOriginAllowed matchar http mot protokolllös wildcard');
assertUnit(isOriginAllowed('https://sub.example.com', array('*.example.com')), 'isOriginAllowed matchar https mot protokolllös wildcard');
assertUnit(!isOriginAllowed('https://evil-example.com', array('*.example.com')), 'isOriginAllowed avvisar spoofing mot wildcard');
assertUnit(!isOriginAllowed("https://example.com\r\nX-Injected: 1", array('*')), 'isOriginAllowed avvisar CRLF-injektion');

$_SERVER['HTTP_HOST'] = 'kartor.example.com';
assertUnit(isSafeReturnUrl('/adm/manage.php'), 'isSafeReturnUrl tillåter relativ sökväg');
assertUnit(isSafeReturnUrl('https://kartor.example.com/karta'), 'isSafeReturnUrl tillåter samma host');
assertUnit(!isSafeReturnUrl('https://evil.test/phish'), 'isSafeReturnUrl avvisar extern host');
assertUnit(!isSafeReturnTo('/relativ'), 'isSafeReturnTo kräver host');
assertUnit(isSafeReturnTo('https://kartor.example.com/karta'), 'isSafeReturnTo tillåter absolut URL när trustedDomain är tomt');

assertSameUnit('&lt;b&gt;&quot;a&#039;b&quot;&amp;&lt;/b&gt;', escapeHtml('<b>"a\'b"&</b>'), 'escapeHtml escapear HTML-tecken och citattecken');
$alertJs = buildErrorAlertJs('Ogiltig säkerhetstoken </script>');
assertUnit(strpos($alertJs, '</script>') === false, 'buildErrorAlertJs escapear </script>');
assertUnit(strpos($alertJs, 'window.onload=function(){alert(') === 0, 'buildErrorAlertJs returnerar onload-alert');

assertSameUnit('../karta.html', buildDefaultMapUrl('karta'), 'buildDefaultMapUrl använder standardmallen från defaultMapUrl.php');
assertSameUnit('../karta/', buildDefaultMapUrl('karta', '../{map}/'), 'buildDefaultMapUrl stöder kartnamn/ i webbroten');
assertSameUnit('../maps/karta.html', buildDefaultMapUrl('karta', '../maps/{map}.html'), 'buildDefaultMapUrl stöder maps/kartnamn.html');
assertSameUnit('../maps/karta/', buildDefaultMapUrl('karta', '../maps/{map}/'), 'buildDefaultMapUrl stöder maps/kartnamn/');
assertSameUnit('../karta%231.html', buildDefaultMapUrl('karta#1', '../{map}.html'), 'buildDefaultMapUrl kodar # som %23');

assertUnit(validateMapStateId('550e8400-e29b-41d4-a716-446655440000'), 'validateMapStateId accepterar giltigt UUID');
assertUnit(!validateMapStateId('inte-ett-uuid'), 'validateMapStateId avvisar ogiltigt id');

// === Text and XML helpers ===
assertSameUnit('Åäö', mbUcfirst('åäö'), 'mbUcfirst hanterar UTF-8 åäö');
assertSameUnit('', mbUcfirst(''), 'mbUcfirst hanterar tom sträng');

if (function_exists('simplexml_load_string')) {
    $qgs = simplexml_load_string(
        '<qgis><layer-tree-group name="root">'
        . '<layer-tree-layer name="vagar" providerKey="postgres" source="dbname=\'gis\' host=db table=&quot;public&quot;.&quot;vagar&quot; (geom)"/>'
        . '<layer-tree-layer name="wms" providerKey="wms" source="url=http://example.test"/>'
        . '</layer-tree-group></qgis>'
    );
    assertUnit($qgs instanceof SimpleXMLElement, 'Test-QGS XML tolkades');
    if ($qgs instanceof SimpleXMLElement) {
        assertSameUnit(array('gis.public.vagar'), array_values(tablesFromQgsXml($qgs)), 'tablesFromQgsXml extraherar postgis-tabell');
        assertSameUnit(array('gis.public.vagar'), array_values(tablesFromQgsXml($qgs, 'vagar')), 'tablesFromQgsXml filtrerar på lagernamn');
    }
}

// === Export bounding box ===
$bbox = exportBoundingBox('100,200,300,300', false, 1000);
assertUnit(is_array($bbox), 'exportBoundingBox returnerar array för giltig rektangel');
if (is_array($bbox)) {
    assertSameUnit(1000, $bbox['width'], 'exportBoundingBox sätter width till longestSide när bredd >= höjd');
    assertSameUnit(500.0, $bbox['height'], 'exportBoundingBox räknar ut proportionerlig height');
}
assertSameUnit(null, exportBoundingBox('100,200,100,200', false, 1000), 'exportBoundingBox returnerar null för tom utbredning');
assertSameUnit(null, exportBoundingBox('abc,1,2,3', false, 1000), 'exportBoundingBox returnerar null för icke-numeriska värden');

// === News helpers ===
$rawNews = array(
    array('new_id' => '1', 'abstract' => 'Nyhet 1', 'text' => 'Text 1', 'reads' => '{alice}', 'deletes' => '{}', 'date' => '2026-01-01'),
    array('new_id' => '2', 'abstract' => 'Nyhet 2', 'text' => 'Text 2', 'reads' => '{}', 'deletes' => '{alice}', 'date' => '2026-01-02'),
    array('new_id' => '3', 'abstract' => 'Nyhet 3', 'text' => 'Text 3', 'reads' => '{}', 'deletes' => '{}', 'date' => '2026-01-03'),
);
$aliceNews = userNews('alice', $rawNews);
assertSameUnit(2, count($aliceNews), 'userNews filtrerar bort användarens raderade nyheter');
$selected = selectNew($aliceNews, '3');
assertSameUnit('Nyhet 3', is_array($selected) ? $selected['abstract'] : null, 'selectNew hittar rätt nyhet');

ob_start();
testUnread('alice', $aliceNews);
$unreadOut = ob_get_clean();
assertSameUnit('true', $unreadOut, 'testUnread ger true när oläst nyhet finns');

ob_start();
testUnread('alice', array($aliceNews[0]));
$readOut = ob_get_clean();
assertSameUnit('false', $readOut, 'testUnread ger false när alla nyheter är lästa');

// === Grouplayerfix cache helpers ===
$savedGetTtl = $_GET['ttl'] ?? null;
unset($_GET['ttl']);
assertSameUnit(600, grouplayerfixCacheTtl(), 'grouplayerfixCacheTtl ger default 600 när ttl saknas');
$_GET['ttl'] = '120';
assertSameUnit(120, grouplayerfixCacheTtl(), 'grouplayerfixCacheTtl läser positivt numeriskt ttl');
$_GET['ttl'] = '-5';
assertSameUnit(600, grouplayerfixCacheTtl(), 'grouplayerfixCacheTtl ignorerar negativt ttl');
if ($savedGetTtl === null) {
    unset($_GET['ttl']);
} else {
    $_GET['ttl'] = $savedGetTtl;
}

$unitCacheFile = 'unit_grouplayerfix_' . bin2hex(random_bytes(8)) . '.cache';
assertSameUnit(null, grouplayerfixCacheRead($unitCacheFile, 60), 'grouplayerfixCacheRead ger null för saknad fil');
assertUnit(grouplayerfixCacheWrite($unitCacheFile, '<xml/>'), 'grouplayerfixCacheWrite skriver fil atomiskt');
assertSameUnit('<xml/>', grouplayerfixCacheRead($unitCacheFile, 60), 'grouplayerfixCacheRead returnerar färskt innehåll');
assertSameUnit(null, grouplayerfixCacheRead($unitCacheFile, 0), 'grouplayerfixCacheRead ger null när TTL löpt ut');
@unlink(cacheStorageDir() . $unitCacheFile);

// === Authorization news iframe URL ===
assertSameUnit('/origo/php/authorization/news-loader.php', newsIframeSrc('/origo/php/authorization/authorization-loader.php'), 'newsIframeSrc väljer news-loader.php vid authorization-loader.php');
assertSameUnit('./news.php', newsIframeSrc('/origo/php/adm/authorization.php'), 'newsIframeSrc väljer ./news.php vid direkt anrop');

// === Source QGS loader ===
$qgsPathOut = null;
assertSameUnit(null, loadSourceQgsXml('svc', 'proj#suffix', $qgsPathOut), 'loadSourceQgsXml returnerar null när .qgs saknas');
assertSameUnit('/services/svc/proj.qgs', $qgsPathOut, 'loadSourceQgsXml bygger förväntad .qgs-sökväg utan #suffix');

// === writeConfig legend URLs & asset tags ===
assertSameUnit(
    'https://wms.example/ows/proj?SERVICE=WMS&REQUEST=GetLegendGraphic&DPI=96&FORMAT=image/png&ICONLABELSPACE=0&LAYERTITLE=TRUE&RULELABEL=FALSE&ITEMFONTSIZE=1&TRANSPARENT=TRUE&BOXSPACE=1.8&SYMBOLWIDTH=6&SYMBOLHEIGHT=6&LAYERSPACE=5&LAYERTITLESPACE=-6&LAYERFONTSIZE=0.5&LAYERFONTCOLOR=%23FFFFFF&LAYERS=vagar',
    buildLegendUrl('https://wms.example/ows', 'proj', 'vagar', 'icon'),
    'buildLegendUrl bygger exakt icon-URL med ?'
);
assertSameUnit(
    'https://wms.example/ows?PATH=/x/proj&SERVICE=WMS&REQUEST=GetLegendGraphic&DPI=72&FORMAT=image/png&ICONLABELSPACE=3&LAYERTITLE=TRUE&RULELABEL=TRUE&TRANSPARENT=TRUE&BOXSPACE=1&SYMBOLWIDTH=6&SYMBOLHEIGHT=4&SYMBOLSPACE=3&LAYERSPACE=5&LAYERTITLESPACE=-5.3&LAYERFONTSIZE=0.5&LAYERFONTCOLOR=%23FFFFFF&LAYERS=vagar',
    buildLegendUrl('https://wms.example/ows?PATH=/x', 'proj', 'vagar', 'extended_72'),
    'buildLegendUrl bygger exakt extended_72-URL med &'
);
assertSameUnit(
    'https://wms.example/ows/proj?SERVICE=WMS&REQUEST=GetLegendGraphic&DPI=96&FORMAT=image/png&ICONLABELSPACE=3&LAYERTITLE=TRUE&RULELABEL=TRUE&TRANSPARENT=TRUE&BOXSPACE=1&SYMBOLWIDTH=6&SYMBOLHEIGHT=4&SYMBOLSPACE=3&LAYERSPACE=5&LAYERTITLESPACE=-5.3&LAYERFONTSIZE=0.5&LAYERFONTCOLOR=%23FFFFFF&LAYERS=vagar',
    buildLegendUrl('https://wms.example/ows', 'proj', 'vagar', 'extended_96'),
    'buildLegendUrl bygger exakt extended_96-URL'
);
assertSameUnit(
    "\n\t\t<link rel=\"stylesheet\" href=\"css/app.css\">",
    renderAssetTags(array('css/app.css'), 'css'),
    'renderAssetTags renderar CSS link-tagg'
);
assertSameUnit(
    "\n\t\t<script src=\"js/app.js\"></script>",
    renderAssetTags(array('js/app.js'), 'js'),
    'renderAssetTags renderar JS script-tagg'
);

// === tableConfigs error handling ===
$tableConfigsThrew = false;
try {
    tableConfigs('maps', array());
} catch (InvalidArgumentException $e) {
    $tableConfigsThrew = true;
}
assertUnit($tableConfigsThrew, 'tableConfigs kastar InvalidArgumentException vid ogiltig källa');

// === configValue ===
$savedCwd = getcwd();
chdir(sys_get_temp_dir());
assertSameUnit('map_configs', configValue('configSchema'), 'configValue läser konstant oberoende av cwd');
if ($savedCwd !== false) {
    chdir($savedCwd);
}

$invalidConfigThrew = false;
try {
    configValue('../etc/passwd');
} catch (InvalidArgumentException $e) {
    $invalidConfigThrew = true;
}
assertUnit($invalidConfigThrew, 'configValue avvisar ogiltigt konstantnamn med InvalidArgumentException');

$missingConfigThrew = false;
try {
    configValue('doesNotExistConstant');
} catch (RuntimeException $e) {
    $missingConfigThrew = true;
}
assertUnit($missingConfigThrew, 'configValue kastar RuntimeException när konstantfil saknas');

echo "Enhetstester klara: {$passed} godkända, {$failed} misslyckade.\n";
exit($failed > 0 ? 1 : 0);
