# Utvecklingsplan

Planen samlar framtida arbete för att förenkla, förtydliga och minska redundans i kod och dokumentation. Den beskriver önskat läge och nästa steg, inte hur koden fungerar i dag; verifierat nuläge, begränsningar och säkerhetsrisker finns i modulreferenserna i `docs/www/adm/`. Genomförda punkter tas bort. Principer och arbetssätt finns i `AGENTS.md`.

## Arbetsregler för planen

- Gör ändringar i små, verifierbara steg. Uppdatera kod och berörd modulreferens i samma ändring.
- Ändra inte POST-namn, command-värden, hidden fields eller databasschema utan separat beslut.
- Nya förbättringsidéer läggs i den här filen, inte som önskelistor i modulreferenserna.
- Faserna står i tänkt körordning. Varje fas gås igenom i detalj med ägaren innan implementationen börjar, så upplägget kan ändras.
- Nya och ändrade funktioner bör få parameter- och returtyper i vanligt läge (ingen bred omskrivning), men typning är en riktlinje och får vika om den försvårar förenkling eller generalisering av koden. Använd nullbara typer (`?string`) eller `mixed` där databasen kan ge `NULL`, och unionstyper som `array|false` där en funktion kan returnera `false`.

## Fas 4. CSRF

- [ ] CSRF-token för skrivande flöden i `manage.php` och `news.php`. `read_json.php` och `sql_import.php` använder redan `generateCsrfToken()` och `validateCsrfToken()`. Ändrar POST-kontraktet (nytt dolt fält), så designen gås igenom innan implementation.

## Modulbacklog

Åtgärder som tidigare stod i modulreferenserna. Risker och begränsningar beskrivs fortfarande där.

- **manage:** slå ihop de två snarlika prefix-strippningarna för `schemas` och `tables` i `printChildSelect`; bryt ut läsningen av en källas `.qgs`-fil, som byggs på samma sätt i `manage.php`, `info.php` och `writeTablesForAllLayers.php`; lägg till null-kontroll för multiselect-knappen i `initMessageListener.js`; överväg semantiska kontroller i `validateUpdate()` (PostgreSQL validerar redan kolumntyperna, inklusive `json`); ersätt `exit(1)` utan meddelande i `tableConfigs()`.
- **writeConfig:** ersätt eller ta bort `fixDuplicateDeclarations`-transformeringen; om den behövs, bygg den på en JavaScript-AST-parser i stället för regex och rad-/klammerheuristik; slå ihop `renderCssTags` och `renderJavaScriptTags`; bryt ut en `buildLegendUrl` utan att ändra värdena (kräver visuell verifiering); städa oanvända delar.
- **info:** bryt ut källdetaljer och AD-användardetaljer ur `info.php`.
- **forwardauth:** rätta docblock i `getOnPremisesSamAccountName`; ta bort eller styr utkommenterade debugblock.
- **authorization:** ta bort det dolda `call`-fältet i `displayLogin()` om ingen avsändare hittas (inget i repot skickar parametern och `login()` läser den inte); bryt ut dubblerad logik för nyhets-iframens URL; läs in `adldap2` först när LDAP används.
- **restrictedLayer:** lägg till `isset()`-kontroll för frågeparametern `PATH`; använd eller ta bort `$cause` i `finishError500`; överväg tydligare filnamn för `authorizationFilter`.
- **grouplayerfix:** rätta operatorprioritet i `getCachedProjectSettings`; ta bort dubblerade kodblock; harmonisera retry med `fetchWithStatus`; samla curl-inställningar.
- **read_json:** ersätt regexen som tar bort administrationsformuläret ur importerad HTML med HTML-parsning eller strukturerad data innan formuläret läggs till; smoke-testa mot en riktig PostgreSQL med specialtecken i titlar, URL:er och beskrivningar samt rollback efter databasfel.
- **read_db_schemas:** utred syftet med `unset($_GET)`.
- **news:** ta bort död kod i `pgNewsArray` och `selectNew`; begränsa `includeDirectory("./functions/common")` till nödvändiga filer.
- **writeTablesForAllLayers:** överväg batchning och framsteg om timeout uppstår vid många lager.
- **export:** ersätt den fasta väntetiden `sleep($cleanupDelay)` före borttagning med en kontroll av att FME läst klart; `urlencode()` lagernamn och bounding box i frågesträngar; skapa tempkataloger med snävare behörighet än `0777`.
