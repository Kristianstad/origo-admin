# Konstanter (constants)

**Plats:** `adm/constants/` (samt vissa på toppnivå, utanför `adm/`)
**Laddas av:** `configValue('<namn>')` (i `functions/common/configValue.php`,
löser sökvägen via `__DIR__` oberoende av `cwd` – se ARCHITECTURE.md).

> Tabellen är sorterad alfabetiskt efter filnamn (samma ordning som i
> `constants/`-mappen) för att göra det lätt att slå upp en specifik
> konstant.

| Konstant | Fil | Beskrivning | Används av |
|---|---|---|---|
| `$adDomain` | `adDomain.php` | AD-domännamn för LDAP-autentisering | authorization |
| `$adGroupFilter` | `adGroupFilter.php` | Lista över AD-grupper som ska filtreras bort ur vyn i manage-verktyget (tom array som standard) | manage |
| `$adldapConfig` | `adldapConfig.php` | LDAP-anslutningsinställningar (adldap2) | authorization |
| `$allowedOrigins` | `allowedOrigins.php` | Tillåtna CORS-ursprung (array av strängar): `'*'` (standard), exakta ursprung (`'https://kartor.example.com'`), wildcard med protokoll (`'https://*.example.com'`) eller utan protokoll (`'*.example.com'`) | common (`sendCorsHeaders`), mapstate |
| `$arrayColumns` | `arrayColumns.php` | Lista över kolumner som är Postgres-arrayer | manage (isArrayColumn) |
| `$authMethod` | `authMethod.php` | Styr autentiseringsmetod (`'ldap'` eller annat) | news, restrictedLayer, export, authorization, forwardauth (indirekt) |
| `$azureConfig` | `azureConfig.php` | Azure AD-appregistrering: clientId, clientSecret, redirectUri, tenant, scopes | forwardauth |
| `$azureFallbackUrl` | `azureFallbackUrl.php` | Fallback-URL för `azure-callback.php` när ingen giltig `return_to`-adress finns i sessionen (standard `'/'`) | forwardauth (`azure-callback`) |
| `$configSchema` | `configSchema.php` | Postgres-schemanamn för appens tabeller | news, mapstate, info, read_db_schemas, export, manage (flera filer), read_schema_tables |
| `$cookieConfig` | `cookieConfig.php` | Cookieinställningar: namn, krypteringsnyckel, livslängd | authorization |
| `$dbhConnectionString` | `dbhConnectionString.php` | Anslutningssträng (`pg_connect`-format) till Origos konfigurationsdatabas — standardanslutningen som `dbh()` faller tillbaka på utan argument | samtliga moduler (indirekt via `dbh()`) |
| `$dbhConnectionStringForUpdated` | `dbhConnectionStringForUpdated.php` | Anslutningssträng för updated-modulen med användaren `origo_updated_readonly`, skapad i `050.postgres.sql` | updated |
| `$defaultMapUrl` | `defaultMapUrl.php` | URL-mall för knappen "Öppna karta" när kartans `url`-fält är tomt. Platshållaren `{map}` ersätts med kart-id (med `#` kodat som `%23`). Relativa sökvägar tolkas från `/adm/`. Vanliga alternativ: `'../{map}.html'` (standard), `'../{map}/'`, `'../maps/{map}.html'`, `'../maps/{map}/'` | manage (`buildDefaultMapUrl`) |
| `$exclusiveOperationGroups` | `exclusiveOperationGroups.php` | Grupper av ömsesidigt exklusiva föräldratabeller; add-knappen döljs om ett objekt redan finns i en annan förälder i samma grupp | manage (`printAddRemoveOperations`) |
| `$exportConfig` | `exportConfig.php` | Inställningar för exportmodulen (`tempRoot`, `fmeResourceRoot`, `fmeJobUrl`, `fmeRepository`, `baseMap`, `defaultSrs`, `longestSide`, `cleanupDelay`) | export |
| `$exportFormats` | `exportFormats.php` | Definition av exportformat (FME-arbetsflöden, källa, hämtningstyp, utdata-sökväg och indataparametrar) | export |
| `$fmeToken` | `fmeToken.php` | Autentiseringstoken mot FME Flow (sätts per installation, standard platshållarvärde) | export |
| `$forwardauthSessionConfig` | `forwardauthSessionConfig.php` | Sessionsinställningar för forward-auth: slideExtension, absoluteMax, baseLifetime | forwardauth |
| `$iconTtl` | `iconTtl.php` | TTL-parameter (sekunder) som läggs till på lagerträdets ikon-URL:er, för cache-brytning. `'-1'` stänger av parametern helt | writeConfig (addLayersToJson) |
| `$idPrefixChildren` | `idPrefixChildren.php` | Tabeller vars id byggs som `<föräldra-id>.<namn>` (databas → schema → tabell), per föräldertabell | manage (`idRenames`) |
| `$idReferenceOverrides` | `idReferenceOverrides.php` | Avvikelser från namnkonventionen som identifierar id-referenser, `"<tabell>.<kolumn>"` → refererad tabell eller `null` | manage (`idReferencedTable`) |
| `$keywordCategorized` | `keywordCategorized.php` | Vilka tabeller som ska nyckelordskategoriseras | manage (printHeadForm; jfr `viewKeywordCategorized()`) |
| `$mapstateMaxUnused` | `mapstateMaxUnused.php` | Dagar innan oanvänt mapstate städas bort | mapstate |
| `$multiselectables` | `multiselectables.php` | Vilka konfigurationsfält som ska ha en multiselect-knapp | manage (printTextarea) |
| `$previewBase` | `previewBase.php` | Bas-URL för förhandsgranskningsläge | writeConfig |
| `$proxyRoot` | `proxyRoot.php` | Bas-URL-prefix, för korrekta länkar bakom proxy | news, authorization, writeConfig, renderCssTags/renderJavaScriptTags |
| `$restrictedServiceUrl` | `restrictedServiceUrl.php` | Bas-URL till bakomliggande karttjänst för restrictedLayer | restrictedLayer |
| `$searchEngineMeta` | `searchEngineMeta.php` | Metadata för strukturerad SEO-data: array med `geo` (`latitude`, `longitude`), `contentLocation` (`name`, `addressLocality`, `addressCountry`) och `publisher` (`name`, `url`) | writeConfig |
| `$sourcesQueryColumns` | `sourcesQueryColumns.php` | Vilka kolumner som ska med som query-parametrar för en källas URL | writeConfig (addSourcesToJson) |
| `$swedishDic` | `swedishDic.php` | Ordlista engelska→svenska för interna typ-/kolumnnamn (map, layer, group, m.fl.), används av `toSwedish()` | manage, info (indirekt via `toSwedish()`) |
| `$tableAliases` | `tableAliases.php` | Alias-mappning för tabellnamn använda av multiselect-knappar | manage (printMultiselectButton) |
| `$trustedDomain` | `trustedDomain.php` | Organisationens internetdomän (till exempel `example.com`). Värdnamn i domänen, den själv och dess underdomäner, godtas som återhämtningsadress efter inloggning och som värd för exportanrop. Tom (standard) godtar alla värdar: fungerar överallt men är mindre säkert, eftersom inloggningen då kan skicka vidare till och exporten anropa vilken värd som helst. Sätt den i produktion | forwardauth (`isSafeReturnTo`), export |
| `$views` | `views.php` | Definierar vilka tabeller/kolumner som visas i respektive vy | manage (printHeadForms) |
| `$webRoot` | `webRoot.php` | Rotkatalog dit publicerade kartor skrivs | writeConfig |
