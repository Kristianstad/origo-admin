# Utvecklingsplan

Planen samlar framtida arbete för att förenkla, förtydliga och minska redundans i kod och dokumentation. Den beskriver önskat läge och nästa steg, inte hur koden fungerar i dag; verifierat nuläge, begränsningar och säkerhetsrisker finns i modulreferenserna i `docs/www/adm/`. Genomförda punkter tas bort. Principer och arbetssätt finns i `AGENTS.md`.

## Arbetsregler för planen

- Gör ändringar i små, verifierbara steg. Uppdatera kod och berörd modulreferens i samma ändring.
- Ändra inte POST-namn, command-värden, hidden fields eller databasschema utan separat beslut.
- Nya förbättringsidéer läggs i den här filen, inte som önskelistor i modulreferenserna.
- Faserna står i tänkt körordning. Varje fas gås igenom i detalj med ägaren innan implementationen börjar, så upplägget kan ändras.
- Nya och ändrade funktioner bör få parameter- och returtyper i vanligt läge (ingen bred omskrivning), men typning är en riktlinje och får vika om den försvårar förenkling eller generalisering av koden. Använd nullbara typer (`?string`) eller `mixed` där databasen kan ge `NULL`, och unionstyper som `array|false` där en funktion kan returnera `false`.

## Fas 3. Större omtag och beteendeförändringar

- [ ] `writeConfig`: ersätt eller ta bort `fixDuplicateDeclarations`-transformeringen; om den behövs, bygg den på en JavaScript-AST-parser i stället för regex och rad-/klammerheuristik.
- [ ] `read_json`: ersätt regexen som tar bort administrationsformuläret ur importerad HTML i `buildLayerInsert()` med HTML-parsning eller strukturerad data innan formuläret läggs till.
- [ ] `export`: ersätt den fasta väntetiden `sleep($cleanupDelay)` före borttagning med en kontroll av att FME läst klart.
- [ ] `news`: överväg att flytta läsmarkering vid `action=load&return=text` från GET till POST med `csrf_token`.
- [ ] `manage`: överväg semantiska kontroller i `validateUpdate()` (PostgreSQL validerar redan kolumntyperna, inklusive `json`).
- [ ] `restrictedLayer`: överväg tydligare filnamn för `authorizationFilter`.
- [ ] `writeTablesForAllLayers`: överväg batchning och framsteg om timeout uppstår vid många lager.

## Fas 4. Design/UX: Färgfält i `Utseende`

- [ ] `manage` (`Utseende`): åtgärda avklippta färgfält (`min-width` eller `<input type="text">` i stället för smal `<textarea>`) och överväg färgförhandsvisning (`<input type="color">`).

## Fas 5. Design/UX: Vyväxlare med klickbara etiketter

- [ ] `manage` (vyväxlare): koppla `<label>` till radioknapparna (`Allt`, `Origo`, `Extra`, `Meta`, `Sök`, `Infoförv`, `Verktyg`) så att texten är klickbar, och överväg flik-/knappstil för tydligare aktiv vy.

## Fas 6. Design/UX: Layout och skannbarhet i redigeringsformulär

- [ ] `manage` (redigeringsformulär): förbättra skannbarheten med tydligare kolumnlayout/gruppering och generösare bredd eller höjdanpassning för långa fält.

## Fas 7. Design/UX: Åtgärdsrad och separation av `Radera`

- [ ] `manage` (åtgärdsrad): separera `Radera` tydligare från övriga knappar (avstånd och varningsfärg vid hover) och överväg tydligare särskiljning/etiketter för ikonknappar (`ⓘ`, `🔍`, `💾`, `⧉`).

## Fas 8. Funktionalitet: Förbättrad markering av osparade ändringar

- [ ] `manage` (osparade ändringar): bygg vidare på befintlig markering av uppdatera-knappen, t.ex. med tydligare visuell indikator och `beforeunload`-varning när formuläret har osparade ändringar.

## Fas 9. Funktionalitet: Statuskvittens efter åtgärder

- [ ] `manage` (statuskvittens): inför en diskret statusrad/toast efter åtgärder (`Uppdatera`, `Skriv kartkonfiguration`, `↻ Restricted-cache`, byte av utseende) i stället för tyst uppdatering eller blockerande `alert()`.

## Fas 10. Funktionalitet: Klient-side JSON-validering i realtid

- [ ] `manage` (JSON-validering i realtid): lägg till klient-side `JSON.parse()`-kontroll vid `blur` för JSON-fält (`FeatureInfoOptions`, `style_config`, `options` m.fl.) med tydlig felmarkering före spara/publicera.
