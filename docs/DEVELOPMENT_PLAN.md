# Utvecklingsplan

Planen samlar framtida arbete för att förenkla, förtydliga och minska redundans i kod och dokumentation. Den beskriver önskat läge och nästa steg, inte hur koden fungerar i dag; verifierat nuläge, begränsningar och säkerhetsrisker finns i modulreferenserna i `docs/www/adm/`. Genomförda punkter tas bort. Principer och arbetssätt finns i `AGENTS.md`.

## Arbetsregler för planen

- Gör ändringar i små, verifierbara steg. Uppdatera kod och berörd modulreferens i samma ändring.
- Ändra inte POST-namn, command-värden, hidden fields eller databasschema utan separat beslut.
- Nya förbättringsidéer läggs i den här filen, inte som önskelistor i modulreferenserna.
- Faserna står i tänkt körordning (oberoende punkter i fas 3 kan tas före fas 2 vid behov, utom `strict_types` som väntar på smoke-testerna i fas 1). Varje fas gås igenom i detalj med ägaren innan implementationen börjar, så upplägget kan ändras.
- Nya och ändrade funktioner bör få parameter- och returtyper i vanligt läge (ingen bred omskrivning), men typning är en riktlinje och får vika om den försvårar förenkling eller generalisering av koden. Använd nullbara typer (`?string`) eller `mixed` där databasen kan ge `NULL`, och unionstyper som `array|false` där en funktion kan returnera `false`.

## Fas 1. Skyddsnät (CI, statisk analys och smoke-test)

- [ ] CI: kör `php -l` över `finalfs/www/adm` och lägg till ett smoke-test mot PostgreSQL för import, CRUD och ångra/gör om.
- [ ] Statisk analys: kör PHPStan på låg nivå (lokalt eller i CI) för att hitta odefinierade variabler, fel antal argument och `null`-användning utan att köra koden.

## Fas 2. `manage.php` delas upp

- [ ] Kommandohandlers för create, copy, delete, restore, undo, redo, update och operation med ett enhetligt resultat (`ok`, `error`, påverkade kartor, historikpost).
- [ ] Transaktionskoordinator för skrivflödet.
- [ ] Separata renderare för vald karta, databas, schema, klass, infogrupp, grupp och barnobjekt.
- [ ] Gemensam builder för metadata-urval (contacts, origins, updates) som i dag upprepas för schema, lager och tabell (källor använder bara contacts).
- [ ] Flytta sidskalet, nyckelordskategori-JavaScript och `onresize`-hanteraren på `<body>` till egna funktioner respektive `js-functions/manage/`.
- [ ] Förtydliga meddelandet när ett databasfel visas i `manage.php`; felets detaljer visas fortfarande för administratören. Bygg alert-strängen med `jsonForInlineJs()` i stället för `str_replace()`.

## Fas 3. Övriga förbättringar

- [ ] Flytta tooltip-skriptet i `topFormHelpButton()` från PHP till `js-functions/`.
- [ ] `writeConfig.php`: ta bort `extract($configTables)` och ersätt `jsonFormat` med `json_encode()` med pretty print.
- [ ] `info`: ersätt `strftime()` (borttagen i PHP 9) och dela upp `printUniqueLogins`.
- [ ] Läs fallback-URL:en i `azure-callback.php` från en konstant i stället för hårdkodade `https://kartor.kristianstad.se` (två ställen). Domänkontrollen i `isSafeReturnTo()` läser redan `constants/trustedDomain.php`.
- [ ] `declare(strict_types=1)` i rena hjälpfiler (target-funktionerna, `pg*ToText`, array-hjälpare) och i nya filer, när smoke-testerna i fas 1 finns på plats. Inte i entry points eller filer som blandar HTML och databasdata.
- [ ] CORS: ny konstant `constants/allowedOrigins.php` och en hjälpfunktion i `functions/common` (till exempel `sendCorsHeaders()`) som skickar `Access-Control-Allow-Origin` och `Vary: Origin` för tillåtna ursprung. Den levererade filen innehåller `'*'` så att dagens beteende bevaras; README beskriver hur listan begränsas. `mapstate.php` använder hjälpfunktionen och svarar 403 på POST från ett ursprung som inte är tillåtet. Hjälpfunktionen kan senare användas av `updated.php`, `restrictedLayer.php` och `news.php` om de behöver anropas från en separat Origo.
- [ ] `mapstate`: begränsa storleken på request-bodyn i `createMapState()` och använd `random_bytes()` för UUID.
- [ ] Avbildsbygget: `.github/workflows/docker-image.yml` skickar build-argumentet `APP_VERSION`, men `Dockerfile` deklarerar bara `ORIGO_VERSION`. Taggen styrs därför av workflow-inmatningen medan basavbildens version styrs av Dockerfile-standardvärdet. Gör versionen entydig, till exempel genom att låta workflowet skicka `ORIGO_VERSION`.
- [ ] Startskripten: `finalfs/start/stage3/200.php` kontrollerar `/etc/ldap/ldap.conf`, men `createLdapConf` skriver `/etc/openldap/ldap.conf`. Kontrollera att filerna är samma fil i basavbilden och samordna sökvägarna.

## Fas 4. CSRF

- [ ] CSRF-token för skrivande flöden i `manage.php` och `news.php`. `read_json.php` och `sql_import.php` använder redan `generateCsrfToken()` och `validateCsrfToken()`. Ändrar POST-kontraktet (nytt dolt fält), så designen gås igenom innan implementation.

## Modulbacklog

Åtgärder som tidigare stod i modulreferenserna. Risker och begränsningar beskrivs fortfarande där.

- **manage:** slå ihop de två snarlika prefix-strippningarna för `schemas` och `tables` i `printChildSelect`; bryt ut läsningen av en källas `.qgs`-fil, som byggs på samma sätt i `manage.php`, `info.php` och `writeTablesForAllLayers.php`; lägg till null-kontroll för multiselect-knappen i `initMessageListener.js`; överväg semantiska kontroller i `validateUpdate()` (PostgreSQL validerar redan kolumntyperna, inklusive `json`); ersätt `exit(1)` utan meddelande i `tableConfigs()`.
- **writeConfig:** ersätt eller ta bort `fixDuplicateDeclarations`-transformeringen; om den behövs, bygg den på en JavaScript-AST-parser i stället för regex och rad-/klammerheuristik; slå ihop `renderCssTags` och `renderJavaScriptTags`; bryt ut en `buildLegendUrl` utan att ändra värdena (kräver visuell verifiering); städa oanvända delar.
- **info:** bryt ut källdetaljer och AD-användardetaljer ur `info.php`; ersätt upprepad inloggningsräkning med en funktion.
- **forwardauth:** rätta docblock i `getOnPremisesSamAccountName`; ta bort eller styr utkommenterade debugblock.
- **authorization:** ta bort det dolda `call`-fältet i `displayLogin()` om ingen avsändare hittas (inget i repot skickar parametern och `login()` läser den inte); bryt ut dubblerad logik för nyhets-iframens URL; läs in `adldap2` först när LDAP används.
- **restrictedLayer:** lägg till `isset()`-kontroll för frågeparametern `PATH`; använd eller ta bort `$cause` i `finishError500`; överväg tydligare filnamn för `authorizationFilter`.
- **grouplayerfix:** rätta operatorprioritet i `getCachedProjectSettings`; ta bort dubblerade kodblock; harmonisera retry med `fetchWithStatus`; samla curl-inställningar.
- **read_json:** ersätt regexen som tar bort administrationsformuläret ur importerad HTML med HTML-parsning eller strukturerad data innan formuläret läggs till; smoke-testa mot en riktig PostgreSQL med specialtecken i titlar, URL:er och beskrivningar samt rollback efter databasfel.
- **read_db_schemas:** utred syftet med `unset($_GET)`.
- **news:** ta bort död kod i `pgNewsArray` och `selectNew`; begränsa `includeDirectory("./functions/common")` till nödvändiga filer.
- **writeTablesForAllLayers:** överväg batchning och framsteg om timeout uppstår vid många lager.
- **export:** ersätt den fasta väntetiden `sleep($cleanupDelay)` före borttagning med en kontroll av att FME läst klart; `urlencode()` lagernamn och bounding box i frågesträngar; skapa tempkataloger med snävare behörighet än `0777`.
