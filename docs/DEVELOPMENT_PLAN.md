# Utvecklingsplan

Planen samlar framtida arbete för att förenkla, förtydliga och minska redundans i kod och dokumentation. Den beskriver önskat läge och nästa steg, inte hur koden fungerar i dag; verifierat nuläge, begränsningar och säkerhetsrisker finns i modulreferenserna i `docs/www/adm/`. Genomförda punkter tas bort. Principer och arbetssätt finns i `AGENTS.md`.

## Arbetsregler för planen

- Gör ändringar i små, verifierbara steg. Uppdatera kod och berörd modulreferens i samma ändring.
- Ändra inte POST-namn, command-värden, hidden fields eller databasschema utan separat beslut.
- Nya förbättringsidéer läggs i den här filen, inte som önskelistor i modulreferenserna.
- Faserna står i tänkt körordning. Varje fas gås igenom i detalj med ägaren innan implementationen börjar, så upplägget kan ändras.
- Nya och ändrade funktioner bör få parameter- och returtyper i vanligt läge (ingen bred omskrivning), men typning är en riktlinje och får vika om den försvårar förenkling eller generalisering av koden. Använd nullbara typer (`?string`) eller `mixed` där databasen kan ge `NULL`, och unionstyper som `array|false` där en funktion kan returnera `false`.

## Fas 1. Utvecklarstöd, dokumentation och formatering

- [ ] Engångsnormalisering av indentering och avslutande radbrytning i en separat formateringscommit: kör `normalizeIndent.php --fix`, lägg till saknad avslutande radbrytning och ta bort extra grundindentering efter `<?php` så att toppnivåkod startar i kolumn 1 enligt vanlig PHP-praxis.
- [ ] Databasschema-översikt: lägg till en kortfattad referens (`docs/www/adm/SCHEMA.md`) över tabellerna i konfigurationsschemat, primärnycklar, array-kolumner samt `edits`- och `news`-tabellerna.
- [ ] Lokal PHPStan: dokumentera enkel lokal körning i `README.md` (eller lägg till en minimal `composer.json` med `require-dev` för `phpstan/phpstan`, exkluderad i `.dockerignore`) så att lokal analys matchar CI.
- [ ] Lokal utvecklingsmiljö: lägg till en minimal `compose.dev.yml` (exkluderad i `.dockerignore`) med PostgreSQL 18 (`finalfs/initdb/`) och PHP med `pgsql` för att köra `tests/smoke.php` och verifiera UI/CSS lokalt.

## Fas 2. Utökat skyddsnät (enhetstester, smoke-test och CI-kontroller)

- [ ] Enhetstester: lägg till ett beroendefritt `tests/unit.php` för rena hjälpfunktioner i `functions/common/` och modulmapparna, och kör det i CI.
- [ ] CI-kontroller för repots konventioner: lägg till ett lint-jobb i `.github/workflows/ci.yml` som kontrollerar LF-radslut, avslutande radbrytning, JS-syntax (`node --check`), filstrukturregler (en funktion/variabel per fil) och dokumentationsdrift (`docsDrift.php`).
- [ ] `read_json`: utöka `tests/smoke.php` med specialtecken i titlar, URL:er och beskrivningar samt rollback efter databasfel.
- [ ] Smoke-test: utöka `tests/smoke.php` med fler moduler (till exempel `news.php` och `writeConfig.php`).
- [ ] Statisk analys: beta stegvis av `phpstan-baseline.neon` och höj PHPStan-nivån över nivå 1.

## Fas 3. Buggfixar, småstädning och säkerhetshärdning

- [ ] `grouplayerfix`: rätta operatorprioritet i `getCachedProjectSettings()`.
- [ ] `manage`: lägg till null-kontroll för multiselect-knappen i `initMessageListener.js`.
- [ ] `restrictedLayer`: lägg till `isset()`-kontroll för frågeparametern `PATH`; använd eller ta bort `$cause` i `finishError500()`.
- [ ] `export`: `urlencode()` lagernamn och bounding box i frågesträngar; skapa tempkataloger med snävare behörighet än `0777`.
- [ ] `news`: ta bort död kod i `pgNewsArray()` och `selectNew()`; begränsa `includeDirectory("./functions/common")` till nödvändiga filer.
- [ ] `forwardauth`: rätta docblock i `getOnPremisesSamAccountName()`; ta bort eller styr utkommenterade debugblock.
- [ ] `authorization`: läs in `adldap2` först när LDAP används; ta bort det dolda `call`-fältet i `displayLogin()` om ingen avsändare hittas (inget i repot skickar parametern och `login()` läser den inte).
- [ ] `read_db_schemas`: utred syftet med `unset($_GET)`.

## Fas 4. Minska duplicering, avkoppla hjälpfunktioner och förenkla moduler

- [ ] Konstanter: inför en gemensam hjälpfunktion (till exempel `configValue()` baserad på `__DIR__`) för att stegvis minska `cwd`-beroendet från relativa `require("./constants/...")` och förenkla `phpstan.neon` samt enhetstester.
- [ ] Felhantering i hjälpfunktioner: flytta ut `exit`/`die`/HTML-utskrift ur hjälpfunktioner (till exempel `tableConfigs()` i `functions/common/`, `pgNewsArray()`, `renderCssTags()` och `renderJavaScriptTags()`) så att de returnerar resultat/fel eller kastar undantag som hanteras i respektive entry point.
- [ ] `manage` / `info` / `writeTablesForAllLayers`: bryt ut läsningen av en källas `.qgs`-fil, som byggs på samma sätt i `functions/manage/prepareUpdatePosts.php`, `info.php` och `writeTablesForAllLayers.php`.
- [ ] `manage`: slå ihop de två snarlika prefix-strippningarna för `schemas` och `tables` i `printChildSelect()`.
- [ ] `info`: bryt ut källdetaljer och AD-användardetaljer ur `info.php`.
- [ ] `authorization`: bryt ut dubblerad logik för nyhets-iframens URL mellan `login()` och `displayLogout()`.
- [ ] `grouplayerfix`: ta bort dubblerade kodblock, harmonisera retry med `fetchWithStatus()` och samla curl-inställningar.
- [ ] `writeConfig`: slå ihop `renderCssTags()` och `renderJavaScriptTags()`; bryt ut en `buildLegendUrl()` utan att ändra värdena (kräver visuell verifiering); städa oanvända delar.

## Fas 5. Större omtag och beteendeförändringar

- [ ] `writeConfig`: ersätt eller ta bort `fixDuplicateDeclarations`-transformeringen; om den behövs, bygg den på en JavaScript-AST-parser i stället för regex och rad-/klammerheuristik.
- [ ] `read_json`: ersätt regexen som tar bort administrationsformuläret ur importerad HTML i `buildLayerInsert()` med HTML-parsning eller strukturerad data innan formuläret läggs till.
- [ ] `export`: ersätt den fasta väntetiden `sleep($cleanupDelay)` före borttagning med en kontroll av att FME läst klart.
- [ ] `news`: överväg att flytta läsmarkering vid `action=load&return=text` från GET till POST med `csrf_token`.
- [ ] `manage`: överväg semantiska kontroller i `validateUpdate()` (PostgreSQL validerar redan kolumntyperna, inklusive `json`).
- [ ] `restrictedLayer`: överväg tydligare filnamn för `authorizationFilter`.
- [ ] `writeTablesForAllLayers`: överväg batchning och framsteg om timeout uppstår vid många lager.
