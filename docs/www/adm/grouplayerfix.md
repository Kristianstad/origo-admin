# Group layer fix-modul (grouplayerfix)

**Entry point:** `adm/grouplayerfix.php`
**Funktionsfiler:** `adm/functions/grouplayerfix/*.php`

## Syfte
En specialiserad proxy mot QGIS Server som löser ett QGIS-specifikt
problem: QGIS Server stödjer inte alltid "grupplager" (ett lagernamn som
egentligen representerar en grupp av flera underliggande lager) för vissa
anropstyper. Denna proxy upptäcker sådana fall, tar reda på gruppens
faktiska underlager (via QGIS-projektets `GetProjectSettings`-XML,
cachad), och expanderar anropet till att gälla alla underlager istället –
transparent för den anropande klienten (Origo-kartan).

Hanterar två specialfall (se nedan) och vidarebefordrar allt annat
oförändrat till QGIS Server.

## Anropas med
`grouplayerfix.php?qgis_url=<url-eller-relativ-path>&<godtyckliga WMS/WFS-parametrar>`

| Parameter | Beskrivning |
|---|---|
| `qgis_url` | HTTP/HTTPS-URL med giltig värd och valfri port 1–65535, eller path som börjar med `/`. Relativ path byggs till full URL från klientens `HTTP_HOST`; URL:er med userinfo avvisas |
| `ttl` | (valfri) Cache-livslängd i sekunder för projektstruktur/describeFeatureType, default 600 |
| övriga | Godtyckliga WMS/WFS-parametrar, vidarebefordras till QGIS Server |

**Specialfall 1 – WMS GetMap med FILTER på grupplager:**
Triggas när `REQUEST=GetMap`, `SERVICE=WMS`, `FILTER` är satt, och
`LAYERS`/`layers` pekar på ett lager som visar sig vara en grupp. Både
`LAYERS` och `FILTER` expanderas till att räkna upp gruppens underlager.

**Specialfall 2 – WFS describeFeatureType på grupplager:**
Triggas när `request=describeFeatureType`, `service=WFS`, `typeName` är
satt. Om `typeName` är en grupp görs **parallella** describeFeatureType-
anrop (via `curl_multi`) mot varje underlager, med individuell retry
(upp till 4 försök per lager, exponentiell backoff), och resultaten slås
ihop till ett enda `featureTypes`-svar.

**Allt annat:** vidarebefordras oförändrat via `forwardToQgisServer()`.

## Loader-filer

`grouplayerfix/grouplayerfix-loader.php` gör `chdir('../adm/')` och
inkluderar `grouplayerfix.php`.

## Beror på
**Common-funktioner** (`adm/functions/common/`, laddas explicit med `require_once` i `grouplayerfix.php`):
- `cacheStorageDir()` – skapar/returnerar `sys_get_temp_dir()/origo-cache/` (`0700`)
- `cacheWriteFile()` – atomisk filskrivning via temporär fil och `rename()`

Modulen inkluderar inte resten av `functions/common/` och har ingen databasanslutning eller session.

**Cache:** filbaserad TTL-cache i `sys_get_temp_dir()/origo-cache/`, delad katalog och atomisk skrivning med övriga cacher i applikationen.

**Externt system:** QGIS Server, anropat via `curl` (både enskilda
anrop och parallella `curl_multi`-anrop).

**Filsystem:** skriver cache-filer atomiskt till `origo-cache/`, läses
tillbaka baserat på filens ändringstid jämfört med TTL.

## Filer och funktioner

*Sorterad alfabetiskt efter filnamn.*

| Fil | Funktion | Beskrivning |
|---|---|---|
| `forwardToQgisServer.php` | `forwardToQgisServer($url, $params, $maxRetries = 4): array` | Skickar ett anrop till QGIS Server via curl, med retry vid transienta fel (ingen HTTP-status alls, d.v.s. nätverksfel, inte vid 4xx/5xx). Returnerar `['body' => ..., 'headers' => ...]` |
| `getCachedDescribeFeatureType.php` | `getCachedDescribeFeatureType($qgisUrl, $typeName): string` | Hämtar describeFeatureType-JSON för ett enskilt lager, cachad i `origo-cache/` enligt TTL |
| `getCachedProjectSettings.php` | `getCachedProjectSettings($qgisUrl): string` | Hämtar QGIS-projektets `GetProjectSettings`-XML, cachad i `origo-cache/` enligt TTL |
| `getLayerNamesInGroup.php` | `getLayerNamesInGroup($xml, $groupName): array` | Rekursiv, namespace-säker XPath-sökning: hittar alla "löv"-lagernamn under en given grupp i projekt-XML:en. Returnerar tom array om `$groupName` inte är en grupp |
| `grouplayerfixCacheRead.php` | `grouplayerfixCacheRead(string $fileName, int $ttl): ?string` | Läser en cachefil ur `origo-cache/` om den finns och är nyare än `$ttl` sekunder; annars `null` |
| `grouplayerfixCacheTtl.php` | `grouplayerfixCacheTtl(int $defaultTtl = 600): int` | Hämtar TTL i sekunder från `$_GET['ttl']` om giltigt positivt tal, annars `$defaultTtl` |
| `grouplayerfixCacheWrite.php` | `grouplayerfixCacheWrite(string $fileName, string $contents): bool` | Skriver en cachefil atomiskt till `origo-cache/` via `cacheWriteFile()` |

## Begränsningar och risker

- `grouplayerfix.php` har i specialfall 2 (describeFeatureType) två
  identiska block efter varandra med kommentar, `$combinedFeatureTypes = []`
  och `$ttl`; den andra tilldelningen skriver över den första med samma
  värden.
- `forwardToQgisServer()` gör om anropet vid *nätverksfel*
  (`$rawResponse === false || $httpCode === 0`), medan `fetchWithStatus()` i
  restrictedLayer-modulen gör om vid *5xx-svar*.
- `grouplayerfix.php` och `restrictedLayer.php` pekar mot **två skilda
  QGIS-tjänster**, så avsaknaden av koppling till restricted-layer-behörigheter och
  `$_SESSION['user']` i grouplayerfix läcker inte skyddad information.
- Curl-inställningarna (`CURLOPT_*`) upprepas tre gånger i
  `grouplayerfix.php` (initiering och retry-block för describeFeatureType)
  och en fjärde gång i `forwardToQgisServer.php`.
