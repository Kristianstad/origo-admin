# Manage-modul (manage)

**Entry point:** `adm/manage.php` (koordinator för request-tolkning, kommandohantering och sidrendering)
**Funktionsfiler:** `adm/functions/manage/*.php` (target-primitiverna ligger i `adm/functions/common/`)
**JS-filer:** `adm/js-functions/manage/*.js` (9 filer)
**Stilmallar:** `adm/styles/manage.css` och `adm/styles/common.css`

## Syfte
Den centrala administrationssidan: en generisk CRUD-motor (skapa, läsa,
uppdatera, radera) för alla konfigurationsobjekt i systemet – kartor,
grupper, lager, källor, tjänster, databaser, scheman, tabeller,
kontroller, plugins, sökmodeller/-tabeller, m.fl. Istället för en separat
sida per objekttyp, hanterar en enda, parametriserad kodväg samtliga
typer, genom att typen (`$type`) och vilken tabell den motsvarar
(`$typeTableName`) räknas ut dynamiskt utifrån vilken knapp som
klickades och vilket fält som postades.

Presenterar en kaskaderande vy: välj en karta → se dess grupper/lager/
kontroller → välj en grupp → se dess undergrupper/lager → välj ett
lager → se och redigera lagrets fullständiga formulär. Motsvarande
kaskad finns för databas → schema → tabell. Vyn Informationsförvaltning
lägger till klass → informationsgrupp → informationsgrupp, med lager och
tabeller som barn på varje nivå.

Skriver ändringar direkt till konfigurationsdatabasen, och markerar
(via `markMapsChanged()`) vilka publicerade kartor som blivit
inaktuella och behöver köras genom `writeConfig.php` igen för att
ändringen ska synas för besökare.

Vyn Sök visar sökmodulens konfiguration (`searchmodels` och `searchtables`) och
tabellerna (`tables`), där vyer kan skapas manuellt; databaserna hanteras i vyn
Meta. Efter en lyckad ändring av `searchmodels`, `searchtables` eller
`databases` anropar `manage.php`
`searchConfigTableChanged()`, som markerar sökkonfigurationens cache som gammal
och bygger om den direkt, även när ett tabell-id har bytts (se search.md).

Efter lyckade ändringar i `layers`, `sources` eller `services` bygger `manage.php`
även om restricted-lagercachen direkt, inklusive create/update/copy/delete,
undo/redo och restore. JSON- och SQL-import uppdaterar inte den cachen; använd
knappen **Bygg om restricted-cache** i Verktyg efter import.

Formulärens renderingsstate skickas explicit genom `inheritPosts`-contexten,
inklusive sessionens `csrf_token` för skrivande kommandon (`create`, `copy`,
`update`, `delete`, `operation`, `undo`, `redo`, `restore`). Vid ogiltig eller
saknad `csrf_token` avvisar `manage.php` det skrivande kommandot med HTTP 400
och en fel-alert utan att utföra någon databasskrivning; läsande POST-anrop
(`get` och dropdown-navigering) kräver inte token. Privata nycklar som
`_viewDepth` och `_formChanged` används internt och filtreras bort av
`printHiddenInputs()`, så formulärhelpers behöver inte läsa globala
PHP-variabler för raderings- eller ändringsstatus.

## Datastrukturen "target"

Ett återkommande begrepp genom hela manage-modulen. Ett **target** är en
liten, enhetlig datastruktur som representerar "ett objekt av en viss
typ", i två varianter:

- **Basic target:** `[$type => $id]`, t.ex. `['layer' => 'vagar#1']`
  – bara typen och dess id, inget annat. Skapas av `makeBasicTarget()`.
- **Full target:** `[$type => $config]`, t.ex.
  `['layer' => ['layer_id' => 'vagar#1', 'title' => 'Vägar', ...]]`
  – typen och hela dess konfigurationsrad från databasen. Skapas av
  `makeFullTarget()` (om du redan har `$config`) eller `toFullTarget()`
  (om du bara har ett basic target och en databaskoppling/configTables,
  och behöver slå upp konfigurationen åt dig).

Ett target är en array med exakt ett nyckel/värde-par och en icke-tom
strängnyckel. `isTarget()` kontrollerar formen, `isBasicTarget()` känner
igen ett strängvärde och `isFullTarget()` känner igen en konfigurations-array.
Target-id måste vara en icke-tom sträng; `'0'` är giltigt.

Detta enhetliga format gör att funktioner som `sqlForUpdate()`,
`sqlForOperation()`, `printChildSelect()` m.fl. kan ta emot "vilket
objekt som helst" utan att bry sig om exakt vilken av de många typerna
(map/layer/group/source/...) det handlar om – de läser typ, id och
konfiguration via target-helpers i stället för att indexera target-arrayen
direkt. Detta är
kärnan i hur manage-modulen kan hantera alla entitetstyper med samma
kodväg istället för att skriva om samma logik för varje typ.

**SQL-generering byggd ovanpå target-infrastrukturen:**
sqlForUpdate($fullTarget, $updatePosts)
├─ targetTable(), targetId()
├─ updatedFullTarget($fullTarget, $updatePosts) → slår ihop nuvarande + nya värden
├─ appendUpdatedColumnsToSql(targetConfig($fullTarget), $sql) → bygger SET-sats + parametrar
└─ targetIdColumn() → bygger WHERE-satsen
→ resultat: `array('sql' => ..., 'params' => ...)` för given target

sqlForOperation($operation, $child, $parent)
→ tar en basic child target och en full parent target, läser förälderns
array-kolumn (t.ex. maps.layers), lägger till/tar bort barnets id och
skriver tillbaka som en ny Postgres-array
→ resultat: `array('sql' => ..., 'params' => ...)` för att koppla/koppla loss två objekt

Target-API:t används också av parent-traverseringen och renderingshjälparna:
`usedInMaps()`, `findParents()` och `findAllParents()` normaliserar inkommande
targets med `toBasicTarget()` och läser typ med `targetType()`, medan
`printChildSelect()`, `printInfoButton()`, `printDeleteButton()` och
add/remove-operationerna använder `targetType()`, `targetId()`,
`targetConfig()` och `targetConfigParam()` i stället för att läsa targetens
nyckel och värde direkt.

`writeConfig.php` använder däremot kartans konfigurationsrad som en lokal
arbetsstruktur för JSON-genereringen. Den är medvetet inte omskriven till
targets, eftersom target-abstraktionen där inte skulle minska komplexiteten.

## Historik: Ångra/Gör om (undo/redo)

Ett fristående historiklager, separat från själva konfigurationstabellerna,
lagrar konfigurationsuppdateringar per objekt och snapshots för objektens
livscykel. Uppdateringar kan ångras/göras om; en radering kan återställas från
sin snapshot. Modellen bygger på tre tabeller i map_configs (definierade i
initdb/060.origo.sql):

- object_identity - en stabil identitet per objekt: target_key
  (<typ>:<id>, se objectHistoryKey()) som primärnyckel, plus target_table
  och target_id.
- edits - en logg av before/after-snapshots (before_data/after_data, json)
  för varje ändring, en rad per ändring, kopplad till target_key.
- edit_cursor - en rad per target_key som pekar ut vilken edits-rad som
  är det aktuella tillståndet (current_edit_id), plus cachade
  can_undo/can_redo-flaggor (visningsflaggorna räknas dock om från grunden
  av historyStateForTarget() snarare än att läsas direkt).

Om ett objekts primärnyckel ändras ligger `target_key` kvar som historikens
identitet, medan `object_identity.target_id` följer det aktuella id:t. Ångra/gör
om skriver snapshotet mot det aktuella id:t, flyttar identitetens id tillsammans
med snapshotet och återställer även referenserna (se "Ändra id på ett objekt").
Historikens snapshots för *andra* objekt uppdateras inte vid ett id-byte; ångrar
man en äldre ändring i ett objekt som refererade till det omdöpta id:t
återställs det gamla id:t i referensen.

## Ändra id på ett objekt

Id:t (primärnyckeln) kan ändras i objektets formulär för alla typer vars formulär
visar id-fältet som skrivbart. Relationerna mellan konfigurationsobjekt lagras som
id:n i kolumner (inga främmande nycklar), så `manage.php` uppdaterar dem i samma
transaktion som objektets egen `UPDATE`:

Vid listning av scheman och tabeller i `manage.php` väljs barn med bokstavlig
`<föräldra-id>.`-prefixmatchning.

- `sqlForIdChange()` bygger satserna. Vilka kolumner som refererar till en tabell
  härleds ur schemat med `idReferencedTable()`: en array-kolumn refererar till
  tabellen med samma namn (eller dess alias i `constants/tableAliases.php`), en
  enkel kolumn till tabellen för typen med samma namn (`source` → `sources`). En
  ny typ som följer namnkonventionerna (`<typ>_id`, tabell `<typ>s`) omfattas därför
  utan kodändring. Array-kolumner måste finnas i `constants/arrayColumns.php`.
- Avvikelser från konventionen anges i `constants/idReferenceOverrides.php`
  (`layers.format` är en MIME-typ och inget id; `layers.style_layer` och
  `layers.type` är id:n utan att heta som sin tabell).
- Id:n som byggs som `<föräldra-id>.<namn>` (databas → schema → tabell, se
  `constants/idPrefixChildren.php`) byts på samma sätt: `idRenames()` listar de
  härledda raderna, som döps om med sina referenser och historikidentiteter.
- Efter lyckad ändring byter `postWithRenamedIds()` ut de valda id:na i `$post`
  (`<typ>Id` och id-kedjorna `groupIds`/`infogroupIds`), så att sidan återläser
  objektet med det nya id:t. De berörda kartorna markeras som ändrade via
  `usedInMaps()` före och efter. Ett id som redan används avvisas av databasens
  primärnyckel och hela ändringen rullas tillbaka.
- Publicerade filer under det gamla kart-id:t tas inte bort av id-bytet.

Skrivsidan: i manage.php:s update-gren sparas konfigurationen som den såg
ut före ändringen ($historyBeforeConfig). recordHistoryEdit() lägger till
före/efter-snapshotet, flyttar edit_cursor dit och kastar bort en ev.
kvarvarande "gör om"-gren. Om historik saknas skapas först en baslinje, så
även objekt som fanns före historikfunktionen får en ångringsbar första
uppdatering. Äldre historik utan baslinje kan också ångra sin första
update-post. Skapa- och kopiera-kommandon sparar en baslinje med
objektets initiala snapshot; baslinjen i sig är inte ångringsbar, men gör
senare uppdateringar ångringsbara, precis som i en vanlig linjär
undo/redo-stack.

Vid radering sparas objektets snapshot i en edit med action `delete`. När en
sådan edit visas finns knappen Återställ. Den återinfogar objektet från det
lagrade snapshotet, markerar raderingshändelsen som `restored` och flyttar
historikmarkören tillbaka till föregående giltiga edit. Raderingen blir inte
ett Gör om-steg; om objektet raderas på nytt skapas en ny raderings-edit.
Delete- och restored-posterna finns kvar i ändringslistan men ingår inte i
undo/redo-kedjan. Återställning är begränsad till den senaste raderingen och
misslyckas om samma id redan används. Knappen ligger först i ändringsformulärets
knapprad, före Backa/Gör om, och använder samma symbol som Backa.

Läsidan: knapparna (printUndoButton()/printRedoButton(), samlade via
printHistoryButtons()) postar target_key/target_table/target_id som dolda
fält i objektets egna redigeringsformulär och bekräftar åtgärden via knappens
egen onclick (inte formulärets onsubmit – ett omslutande `<form>` hade
tyst kastats bort av webbläsaren eftersom formulär inte får nästlas, vilket
ursprungligen gjorde att bekräftelsedialogen aldrig visades). manage.php har en
egen dispatch-gren för dessa två kommandon (parallell med
copy/create/delete/update/operation) som anropar applyHistoryNavigation():
den flyttar edit_cursor ett steg i given riktning och skriver tillbaka
before_data (undo) eller after_data (redo) till objektets tabell.
Restore har en separat dispatch-gren som anropar `restoreDeletedEdit()` med
`restoreEditId` och validerar snapshotet innan raden återinfogas.

Medvetet avgränsat: create/copy ger en baslinje men går inte själva att
ångra. Radering kan återställas från edit-vyn, men ingår inte som ett steg
i Gör om. Återställning misslyckas om samma id redan finns eller snapshotet
inte längre är giltigt.

UI: printHistoryButtons() döljer bägge knapparna helt om varken ångra
eller gör om är möjligt för objektet (t.ex. inga sparade ändringar än).
Knapparna är just nu inkopplade i printSimpleEntityForm() (alla
"enkla"-formulär) samt i printMapForm.php, printLayerForm.php,
printSourceForm.php, printServiceForm.php och printTableForm.php.

Formulär och åtgärdsknappar: knapphelpers som renderas inuti ett
entitetsformulär får inte skapa egna nästlade `<form>`-element. Sådana
element ignoreras eller omtolkas av webbläsarens HTML-parser och kan göra
att knappar skickar fel formulär eller tappar sin bekräftelse. Submit-
åtgärder som Uppdatera/Kopiera/Radera/Backa/Gör om använder entitetens
befintliga POST-formulär och bekräftar via knappens `onclick`. Fristående
GET-åtgärder (Info, läs in schema/tabeller, publicera, exportera och
förhandsgranska) använder typknappar utan eget formulär och riktar
begäran till `topFrame`, `hiddenFrame` eller ett nytt fönster. Avbryt i
bekräftelserna för Radera, publicera och inläsning stoppar åtgärden.

Bläddringsbar logg: `edits`-tabellen är tillagd som en vanlig, bläddringsbar
entitetstyp ("Ändringar") under vyn "Verktyg" (`constants/views.php`), via
`printEditForm.php` (följer det "enkla"-mönstret). Nästan alla fält är
readonly (systemgenererad revisionsdata) – endast `abstract`/`info` är
redigerbara, så en administratör kan skriva en läsbar förklaring till en
lagrad ändring i efterhand. En `delete`-post har dessutom knappen Återställ.
Radera och Skapa kopia är dolda för edits, liksom skapa-fältet i toppraden.
`object_identity`/`edit_cursor` är medvetet
**inte** exponerade i någon vy – de är intern bokföring, inte något en
administratör behöver bläddra i direkt. Typen `edit`/`edits` har fältnamn
och hjälptexter precis som övriga typer: översättning i
`constants/swedishDic.php` och `help_id`-poster (`edit:<fält>`) i
`initdb/060.origo.sql`.

## Mönster: enkla entitetsformulär (printKeywordForm, printAduserForm, m.fl.)

Flera `print<Typ>Form`-funktioner använder nu den gemensamma
`printSimpleEntityForm()`-funktionen:

```php
function print<Typ>Form($target, $inheritPosts, $helps=array())
{
  printSimpleEntityForm($target, $type, $fields, $inheritPosts, $helps, $extras);
}
```

Varje wrapper deklarerar en ordnad `$fields`-array. Fältdefinitionerna
stöder textarea med valfri `readonly`-flagga och select-fält med sina
optioner. `$extras` stöder ledande knappar före historikknapparna,
inline-knappar (t.ex. databasens `printReadDbSchemasButton` och gruppens
preview), valfri visning av Kopiera/Radera samt sektioner efter formuläret
(kontrollens och gruppens add/remove-operationer).
Funktionsnamnen och deras publika argument är oförändrade eftersom
`manage.php` fortfarande använder dynamisk dispatch. Före anropet kontrolleras
att target-tabellen finns i den laddade konfigurationen och att motsvarande
`print<Typ>Form()` finns; annars avvisas targeten via `invalidTarget()`.

**Instanser av mönstret (sorterad alfabetiskt efter filnamn):**

| Fil | Typ | Fält utöver id/abstract/info | Extra knappar/sektioner |
|---|---|---|---|
| `printAduserForm.php` | aduser | name, email, company, department, lastlogin, adgroups (samtliga skrivskyddade utom abstract/info) | – |
| `printClasseForm.php` | classe | infogroups, layers, tables | `printAddRemoveOperations` |
| `printContactForm.php` | contact | name, web, email | – |
| `printControlForm.php` | control | options, css, js, onload | `printAddOperation`/`printRemoveOperation` mot maps |
| `printDatabaseForm.php` | database | connectionstring, usepconnect (select f/t) | `printReadDbSchemasButton` |
| `printEditForm.php` | edit | target_key, target_table, target_id, date, action, changed_by, before_data, after_data (samtliga readonly) | Återställ för delete-poster; Skapa kopia/Radera döljs |
| `printExttoolForm.php` | exttool | url | `printUrlButton` |
| `printFooterForm.php` | footer | img, url, text | – |
| `printFormatForm.php` | format | (endast format_id, ingen extra) | – |
| `printGroupForm.php` | group | layers, groups, title, expanded (select), show_meta (select), keywords | `printConfigPreviewButton`, `printAddOperation`/`printRemoveOperation` mot maps OCH groups (två par) |
| `printHelpForm.php` | help | (endast help_id/abstract/info, etiketterna är "Verktygsfält"/"Hjälptext" istället för "Id"/"Beskrivning") | – |
| `printInfogroupForm.php` | infogroup | infogroups, layers, tables | `printAddRemoveOperations` |
| `printKeywordForm.php` | keyword | – | – |
| `printMapstateForm.php` | mapstate | mapurl, state, created, lastuse, preserve (select) | – |
| `printNewForm.php` | new | text, date, reads, deletes | – |
| `printOriginForm.php` | origin | name, web, email | – |
| `printPluginForm.php` | plugin | css_files, css, js_files, js, onload | `printAddOperation`/`printRemoveOperation` mot maps |
| `printProj4defForm.php` | proj4def | code, projection, projectionextent, alias | – |
| `printSchemaForm.php` | schema | keywords, contact (select), origin (select), updated, update (select) | `printReadSchemaTablesButton` |
| `printSearchmodelForm.php` | searchmodel | searchtables (flervalsknapp), limit, liverows | – |
| `printSearchtableForm.php` | searchtable | titlefield, mode (select), sortmode (select), ttl, maxcacheagefactor, limit, usecentroid (select f/t), table (select bland tabellerna), searchfield, geometryfield, gidfield, customtype, fields | – |
| `printSkinForm.php` | skin | Färg-, typografi-, ram-, radie- och skugginställningar | `printActivateSkinButton` |
| `printTilegridForm.php` | tilegrid | tilesize | – |

## Entitetsformulär (utökade/komplexa varianter)

Till skillnad från "enkla"-mönstret (föregående omgång) har dessa
betydande typspecifik villkorslogik:

| Fil | Typ | Komplexitet |
|---|---|---|
| `printLayerForm.php` | layer | **Den mest komplexa print*Form-funktionen i hela modulen.** Djupt kaskaderande synlighetslogik (nästlade `<span style="display:none">`-block) beroende på lagertyp (WFS/WMS/GROUP/GEOJSON), stilkonfiguration, ikon-inställningar. Använder genomgående ett mönster där dolda fält "bevaras" via `printHiddenInputs()` när motsvarande synliga fält döljs, så att värdet inte går förlorat vid nästa uppdatering trots att fältet inte visas |
| `printMapForm.php` | map | Störst antal fält av alla enkla formulär (30+), unika knappar: `printWriteConfigButton`, `printExportJsonButton`, `printUrlButton` – detta är alltså formuläret som triggar hela writeConfig-publiceringen |
| `printTableForm.php` | table | Gör ett **extra, eget databasanrop** (`dbh($dbhConnectionString)` + `updatedFromTable()`) mitt i renderingen för att visa senaste ändringsdatum – enda formuläret som pratar med en annan databas än konfigurationsdatabasen under rendering |
| `printServiceForm.php` | service | Villkorlig visning baserat på tjänstetyp, med `printHiddenInputs()`-bevarande mönster likt layer/source |
| `printSourceForm.php` | source | Villkorlig visning baserat på tjänstetyp (`File`/`OpenStreetMap` döljer flera fält) |

## Formulärbyggstenar

*Sorterad alfabetiskt efter filnamn.*

| Fil | Funktion | Beskrivning |
|---|---|---|
| `printTilegridForm.php` | (enkelt mönster) | tilesize, standardfält i övrigt |
| `printUndoButton.php` | `printUndoButton($target, $visible=true)` | "Backa"-knappen: postar `target_key`/`target_table`/`target_id` och `command=undo`, med JS-bekräftelsedialog. Se "Historik: Ångra/Gör om" ovan |
| `printUpdateButton.php` | `printUpdateButton($type, $formChanged=false)` | "Uppdatera"-knappen. Får ändringsstatus som argument; `manage.php` skickar statusen via `_formChanged` i `inheritPosts` efter ett misslyckat sparförsök |
| `printUpdateForm.php` | (enkelt mönster) | Namnet är missvisande – detta gäller entiteten "update" (en uppdateringsrutin/schema för när data anses föråldrad, kopplat till `updated`-modulen), inte formulärets egen uppdateringsknapp. Fält: `interval` (tidsintervall som text, t.ex. "+1 month" – ser ut som PHP:s `strtotime()`-kompatibla format), `method` (manuellt/automatiskt) |
| `printUpdateSelect.php` | `printUpdateSelect($fullTarget, $configParamValues, $class, $label, $help=false, $options=null, $onchange='')` | Motsvarigheten till `printTextarea()` för `<select>`. Associativa alternativ mappar postat värde till synlig etikett; boolean-fält använder `booleanSelectOptions()` (`f` visas som `☐ Nej`, `t` som `☑ Ja`) |
| `printUrlButton.php` | `printUrlButton($url, $type)` | Typknapp som öppnar en URL i ny flik utan att skapa ett nästlat formulär; använder typen för knapptexten, exempelvis karta eller externt verktyg |
| `printViewSwitcher.php` | `printViewSwitcher($view)` | Radioknappar för att växla mellan vyer (`constants/views.php`), autopostar vid ändring |
| `printWriteConfigButton.php` | `printWriteConfigButton($mapId, $changed='f')` | Typknapp som efter bekräftelse anropar `writeConfig.php` i `hiddenFrame` via `manageActions.js` (utan nästlat formulär). Visar "ändrad"-styling om `maps.changed = 't'` (satt av `markMapsChanged()`) |
| `recordHistoryEdit.php` | `recordHistoryEdit($dbh, $target, $action, $beforeConfig, $afterConfig): bool` | Sparar update/create/copy/delete-snapshots, skapar baslinje vid behov (även vid restore utan föregående giltig edit) och flyttar `edit_cursor`; update kastar en kvarvarande gör-om-gren. Se "Historik: Ångra/Gör om" ovan |
| `restoreDeletedEdit.php` | `restoreDeletedEdit($dbh, $editId): array` | Validerar och återställer objektet från senaste delete-editens snapshot i en transaktion; markerar posten som restored och flyttar historikmarkören tillbaka utan redo-radering |

## Anropas med
`manage.php?view=<vy>` (GET för vy) + POST med formulärdata

| Parameter | Beskrivning |
|---|---|
| `view` (GET) | Styr vilken uppsättning kolumner/urvalsformulär som visas överst (t.ex. "Origo"-vyn för kartkonfiguration kontra en annan vy för databaskonfiguration – exakt vilka vyer som finns kräver `viewKeywordCategorized`/`views.php`-konstanten) |
| `<typ>Id` | Väljer ett specifikt objekt av given typ (t.ex. `mapId`, `layerId`, `groupId`) |
| `groupId` / `groupIds` | Håller reda på hela kedjan av nästlade grupper från rot till vald undergrupp |
| `infogroupId` / `infogroupIds` | Håller reda på hela kedjan av nästlade informationsgrupper från rot till vald undergrupp |
| `<typ>IdNew` | Nytt id vid skapande av ett objekt |
| `<typ>IdDel` | Id att radera |
| `update<Fält>` | Ett formulärfälts nya värde vid uppdatering (t.ex. `updateTitle`, `updateAbstract`) |
| `<knapp med kommando>` | Formulärknappens `name`/`value` avslöjar `$type` och `$command` (`copy`/`create`/`delete`/`update`/`operation`/`undo`/`redo`/`restore`), tolkas av `postButton()` |
| `to<Typ>Id` / `from<Typ>Id` | Vid `operation`-kommandot: lägg till/ta bort ett barn-objekt från en förälder (map/group/classe/infogroup) |
| `target_key` / `target_table` / `target_id` | Vid `undo`/`redo`-kommandot: identifierar vilket objekt historiken gäller (se "Historik: Ångra/Gör om" ovan), postas som dolda fält av `printUndoButton()`/`printRedoButton()` |
| `restoreEditId` | Vid `restore`-kommandot: id för delete-edit-posten vars snapshot ska återställas; posten och snapshotet hämtas och valideras på serversidan |

## Beror på
**Common-funktioner** (`adm/functions/common/`):
- `dbh()`, `configTables($dbh)`
- `pkColumnOfTable()`, `arrayColumnSearch()`, `pgArrayToPhp()`,
  `assocArrayValues()`, `findAllParents()`

## Filer och funktioner (target-hantering och POST-tolkning)

*Sorterad alfabetiskt efter filnamn (samma ordning som i
`functions/manage/`-mappen).*

| Fil | Funktion | Beskrivning |
|---|---|---|
| `appendUpdatedColumnsToSql.php` | `appendUpdatedColumnsToSql($dbColumns, $sql, $params=[]): array` | Bygger vidare på en SQL-sträng med parameteriserade `"kolumn" = $N`-par för en `UPDATE`-sats. Kolumnnamnen valideras (`[A-Za-z_][A-Za-z0-9_]*`, annars `invalidTarget()`) och citeras, så att reserverade ord som `limit` kan vara kolumnnamn. Tomma värden (inkl. `'{}'`/`'{{}}'`, tomma Postgres-arrayer) blir `NULL`; returnerar SQL och parametrar |
| `applyHistoryNavigation.php` | `applyHistoryNavigation($dbh, $targetKey, $direction): array` | Flyttar `edit_cursor` ett steg `undo`/`redo` för given `$targetKey` och skriver tillbaka rätt snapshot (`before_data`/`after_data`) till objektets tabell. Returnerar `['ok', 'target_table', 'target_id', 'renames', 'error']` (`renames` från `idRenames()` när snapshotet byter id; `target_id` är det id objektet har efteråt). Se "Historik: Ångra/Gör om" ovan |
| `buildDefaultMapUrl.php` | `buildDefaultMapUrl(string $mapId, ?string $template = null): string` | Bygger reserv-URL för knappen "Öppna karta" när en kartas `url`-fält är tomt, utifrån `$defaultMapUrl` i `constants/defaultMapUrl.php` (platshållaren `{map}` ersätts med kart-id där `#` kodas som `%23`) |
| `buildErrorAlertJs.php` | `buildErrorAlertJs(string $message): string` | Bygger `window.onload`-alertskript med `jsonForInlineJs()` för fel- och bekräftelsemeddelanden i `manage.php` |
| `categories.php` | `categories($config, $catParam): array` | Bygger en nyckelordskategorisering: går igenom en hel tabellkonfiguration och grupperar rad-id:n (`$catParam`, primärnyckelkolumnen) efter deras `keywords`-fält. Lägger alltid till en `"Alla"`-kategori med samtliga id:n överst |
| `categoryPosts.php` | `categoryPosts($post): array` | Filtrerar `$post` till fält vars namn slutar på `Category` |
| `deleteIdSql.php` | `deleteIdSql($id, $tableName): array` | Bygger parameteriserad `DELETE`-sats för given tabell och id; returnerar SQL och parametrar |
| `dispatchManageCommand.php` | `dispatchManageCommand($dbh, string $postButton, array $post, array $configTables): array` | Routar formulärkommandon (`create`, `copy`, `update`, `delete`, `operation`, `undo`, `redo`, `restore`) till respektive `handle*Command()` och returnerar en enhetlig resultatstruktur |
| `executeManageTransaction.php` | `executeManageTransaction($dbh, array $commandResult, array &$post, array &$idPosts, array &$groupIdsArray, array &$infogroupIdsArray, array &$configTables, array $keywordCategorized, array &$categoriesByTable): array` | Transaktionskoordinator för skrivflödet: kör `BEGIN`/`COMMIT`/`ROLLBACK` för `statements`, formaterar tydliga databasfel med `buildErrorAlertJs()`, laddar om `$configTables`, uppdaterar sök-/restricted-cacher, applicerar id-byten, markerar påverkade kartor via `markMapsChanged()` och loggar historik |
| `focusTable.php` | `focusTable($idPosts): string\|null` | Avgör vilken tabell som är "i fokus" utifrån vilka `*Id`-fält som postats – prioriterar map/database/schema/group före övriga typer, annars härleds tabellen från det första postade id-fältets namn |
| `handleCopyCommand.php` | `handleCopyCommand(string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array` | Hanterar `copy`: validerar uppdateringsfält, genererar unikt `-kopia`-id och returnerar `insertIdSql` + `sqlForUpdate` |
| `handleCreateCommand.php` | `handleCreateCommand(string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array` | Hanterar `create`: kontrollerar unikhet och returnerar `insertIdSql` samt baslinjehistorik |
| `handleDeleteCommand.php` | `handleDeleteCommand($dbh, string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array` | Hanterar `delete`: kontrollerar referenser via `findAllParents()`, samlar före-snapshot och returnerar `deleteIdSql` eller felmeddelande |
| `handleHistoryCommand.php` | `handleHistoryCommand($dbh, string $command, string $type, string $typeTableName, string $typeTablePkColumn, array $post): array` | Hanterar `undo`/`redo` via `applyHistoryNavigation()` samt beräknar påverkade kartor före/efter |
| `handleOperationCommand.php` | `handleOperationCommand(string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array` | Hanterar `operation` (`add`/`remove` mot `map`/`group`/`classe`/`infogroup`) via `sqlForOperation()` |
| `handleRestoreCommand.php` | `handleRestoreCommand($dbh, string $type, string $typeTableName, string $typeTablePkColumn, array $post): array` | Hanterar `restore` för raderade `edits`-poster via `restoreDeletedEdit()` |
| `handleUpdateCommand.php` | `handleUpdateCommand(string $type, string $typeTableName, string $typeTablePkColumn, array $post, array $configTables): array` | Hanterar `update`: förbereder och validerar uppdateringsfält, bygger `sqlForUpdate()` samt `sqlForIdChange()` vid id-byte |
| `hasStringKeys.php` | `hasStringKeys(array $array): bool` | Kontrollerar om en array har minst en textnyckel (dvs. är associativ snarare än numeriskt indexerad). Används av `printSelectOptions()` |
| `historyStateForTarget.php` | `historyStateForTarget($dbh, $target): array` | Läser `edit_cursor`/`edits` för given target och räknar från grunden ut `['undo', 'redo', 'current_edit_id', 'edits', 'index']`. Används av `printHistoryButtons()` för att avgöra vilka knappar som ska visas |
| `idPosts.php` | `idPosts($post): array` | Filtrerar `$post` till fält vars namn slutar på `Id`, med undantag för operationernas `from/to`-fält för map, group, classe och infogroup |
| `idReferencedTable.php` | `idReferencedTable($table, $column, $configTables): string\|null` | Returnerar tabellen vars id:n kolumnen innehåller, eller `null`. Härleds ur namnkonventionerna och `constants/idReferenceOverrides.php`; se "Ändra id på ett objekt" |
| `idRenames.php` | `idRenames($table, $oldId, $newId, $configTables): array` | Listar `[tabell, gammalt id, nytt id]` för objektet och för rader vars id byggs av dess id (`constants/idPrefixChildren.php`) |
| `isArrayColumn.php` | `isArrayColumn($column): bool` | Kontrollerar om en given kolumn är en Postgres-array-kolumn, genom att slå upp den mot listan i `constants/arrayColumns.php`. Avslutar programmet (`die()`) om `$column` inte är en icke-tom sträng |
| `markMapsChanged.php` | `markMapsChanged(&$dbh, $mapIds): void` | Sätter `maps.changed = 't'` för samtliga angivna kartor med parameteriserad `WHERE map_id IN (...)`. Detta är motparten till `markMapUnchanged()` i writeConfig-modulen |
| `metadataSelectables.php` | `metadataSelectables(array $configTables, bool $includeOriginsAndUpdates = true): array` | Bygger gemensamma valbara metadatalistor (`contacts`, samt `origins` och `updates` när `$includeOriginsAndUpdates` är `true`) för schema-, lager-, tabell- och källformulär |
| `objectHistoryKey.php` | `objectHistoryKey($target): string` | Bygger den stabila historiknyckeln `<typ>:<id>` (`target_key`) för ett objekt, utifrån `targetType()`/`targetId()`. Se "Historik: Ångra/Gör om" ovan |
| `prepareUpdatePosts.php` | `prepareUpdatePosts(string $type, string $id, array $post, array $config, array $configTables): array` | Förbereder postade `update*`-fält för `update` och `copy`: konverterar radbrytningar i `abstract` för lager/grupper samt berikar `layer`/`source` med metadata från QGIS `.qgs`-fil |
| `postButton.php` | `postButton($post): string\|null` | Hittar namnet på den POST-parameter vars namn slutar på `Button` – det är detta namn (`<typ>Button`) som `manage.php` sedan bryter isär för att få fram `$type` |
| `postedIdList.php` | `postedIdList($post, $key): array` | Läser en kommaseparerad id-kedja (t.ex. `groupIds`) ur `$post` som array |
| `postWithRenamedIds.php` | `postWithRenamedIds($post, $renames): array` | Byter ut omdöpta id:n bland de valda id:na i `$post` (`<typ>Id` och `<typ>Ids`) |
| `printActivateSkinButton.php` | `printActivateSkinButton(string $skinId): void` | Renderar skinvalsknappen; `manageActions.js` sparar skin-id:t i cookien och laddar om sidan |
| `printAddOperation.php` | `printAddOperation($target, $addToTable, $buttontext, $inheritPosts)` | Skriver ut ett litet formulär: en dropdown med tillgängliga föräldrar (t.ex. kartor eller grupper) + en knapp som postar `operation`-kommandot för att lägga till `$target` i den valda föräldern |
| `printChildSelect.php` | `printChildSelect($target, $column, &$thClass, $heading, $inheritPosts, $groupLevel=1, $selectedValue=null)` | Den mest komplexa av dessa byggstenar: skriver ut en kolumn i "barn-urvalsraden" (t.ex. vilka lager/grupper/kontroller finns i vald karta). Hanterar specialfall för `schemas`/`tables` och nästlade `groups`/`infogroups`, där respektive id-kedja byggs baserat på djup |
| `printChildSelectRow.php` | `printChildSelectRow($hrClass, $target, $childSelects, $inheritPosts, $groupLevel=1)` | Skriver ut en rad av `printChildSelect()`-kolumner (`$childSelects` = lista av `[kolumn, rubrik, valtVärde]`) inledd av en horisontell linje, men ingenting alls om ingen kolumn har något att visa |
| `printClearSearchCacheButton.php` | `printClearSearchCacheButton()` | Toppknappen "Töm sökcache" i vyn Sök. Efter bekräftelse anropar `manageActions.js` `clearSearchCache.php` i `hiddenFrame`, som tar bort söktabellernas resultatcachar och markerar sökkonfigurationens cache som gammal och bygger om den direkt; se search.md |
| `printRebuildRestrictedCacheButton.php` | `printRebuildRestrictedCacheButton()` | Toppknappen "Bygg om restricted-cache" i Verktyg. Efter bekräftelse bygger `rebuildRestrictedCache.php` om restricted-lagercachen atomiskt; vid fel lämnas en tidigare cache kvar |
| `printAddRemoveOperations.php` | `printAddRemoveOperations($target, $operationTables, $inheritPosts, $labels=array())` | Gemensam renderer för add/remove-operationer. `exclusiveOperationGroups.php` kan ange singleton-poster eller grupper av ömsesidigt exklusiva föräldratabeller; add-knappen döljs när målet redan finns i någon förälder i gruppen |
| `printConfigPreviewButton.php` | `printConfigPreviewButton($mapId, $group=null, $layer=null)` | Typknapp som öppnar en förhandsgranskning via `writeConfig.php?getHtml=y` i en ny flik, utan att skriva till disk eller skapa ett nästlat formulär. Kan begränsas till en specifik grupp eller ett specifikt lager |
| `printCopyButton.php` | `printCopyButton($type)` | Enkel "Spara kopia"-knapp (`command=copy`) |
| `printDeleteButton.php` | `printDeleteButton($target, $deleteConfirmStr, $inheritPosts)` | Raderaknapp med `onclick`-bekräftelse; skickar delete-kommandot via det omgivande entitetsformuläret, utan att skapa ett eget formulär. Visas bara när `_viewDepth` i `inheritPosts` är `1` |
| `printExportJsonButton.php` | `printExportJsonButton($mapId)` | Typknapp som laddar ner kartans JSON-konfiguration via `writeConfig.php?getJson=y&download=y` i den dolda iframen (`hiddenFrame`) så sidan inte navigerar bort; inget nästlat formulär |
| `printHeadForm.php` | `printHeadForm($tableConfig, $inheritPosts)` | Skriver ut en enskild kolumn i toppradens urvalsformulär: en dropdown för att välja befintligt objekt (med ev. nyckelordskategorisering) + normalt ett textfält och en knapp för att skapa nytt. Skapadelen döljs för `edits`. Dropdownens värde är alltid tabellens id-kolumn, men för `contact`/`origin` visas `name` som etikett och för `edit` visas `target_key` (objektet ändringen gäller) istället för det annars intetsägande `edit_id`:t – ordningen hålls kronologisk (via `preserveOrder` i `printSelectOptions()`) eftersom `allFromTable()` redan läser raderna sorterade på `edit_id` |
| `printHeadForms.php` | `printHeadForms($view, $configTables, $focusTable, $inheritPosts)` | Skriver ut hela toppraden av urvalsformulär, en `printHeadForm()`-kolumn per tabell som ingår i vald `$view` (styrt av `constants/views.php`). Placerar `$focusTable` först och ger den fokus-styling |
| `printHelpButton.php` | `printHelpButton($type, $configParam=null, $buttonText='?', $buttonClass='smallHelpButton')` | Liten "?"-knapp bredvid ett fält, öppnar/togglar hjälptext för just det fältet (`help.php?id=<type>[:<configParam>]`) i topFrame |
| `printHiddenInputs.php` | `printHiddenInputs($inheritPosts)` | Skriver ut ett dolt `<input>` per nyckel/värde i `$inheritPosts`, för att bevara navigeringskontext genom formulärinskick |
| `printHistoryButtons.php` | `printHistoryButtons($target, $dbh=null, $inheritPosts=array())` | Skriver ut "Backa"/"Gör om"-knapparna för given target, efter att ha frågat `historyStateForTarget()` om vilka som är tillgängliga. Öppnar/stänger en egen databaskoppling om ingen skickas in. Se "Historik: Ångra/Gör om" ovan |
| `printInfoButton.php` | `printInfoButton($basicTarget)` | Typknapp som öppnar `info.php` i `topFrame` för given target via `manageActions.js`, utan eget formulär |
| `printKeywordCategoryScripts.php` | `printKeywordCategoryScripts(array $keywordCategorized, array $categoriesByTable): string` | Skriver ut JS-variablerna för nyckelordskategorier med `jsonForInlineJs()` och returnerar anropen till `updateSelect()` |
| `printManagePageEnd.php` | `printManagePageEnd(): void` | Skriver ut avslutande JS-bootstrap (`formChangeButton()`, `manageActions()`, `textareaState()`, `initMessageListener()`, `initResizeImages()`) samt `</body></html>` |
| `printManagePageStart.php` | `printManagePageStart(?string $view, array $configTables, ?string $focusTable, array $inheritPosts, array $currentSkin, array $keywordCategorized, array $categoriesByTable, array $categoryPosts, array $idPosts, string $errorAlert = ''): void` | Skriver ut sidskalet för `manage.php`: `<head>`, JS, skin och stilmallar, toppknappar, vyväxlare, iframes, `printHeadForms()` samt initialt skriptblock med fel-alert och nyckelordskategorier |
| `printMultiselectButton.php` | `printMultiselectButton($configParam, $value=null, $textareaId, $buttonText='+', $buttonClass='smallMultiselectButton')` | Knapp som öppnar multiselect-verktyget i topFrame för ett givet fält, via samma `<textareaId>::<tabell>:<värden>`-kodning som beskrivs i `multiselect.md` |
| `printReadDbSchemasButton.php` | `printReadDbSchemasButton($databaseId)` | Typknapp som efter bekräftelse anropar `read_db_schemas.php` i `hiddenFrame` och skickar om databasurvalet efter 1 sekund; hanteras av `manageActions.js`. Avbryt stoppar båda åtgärderna; inget nästlat formulär |
| `printReadSchemaTablesButton.php` | `printReadSchemaTablesButton($schemaId)` | Motsvarande för `read_schema_tables.php`, hanterad av `manageActions.js`; Avbryt stoppar anrop och formulärresubmit |
| `printRemoveOperation.php` | (samma mönster som `printAddOperation.php`, se ovan) | Motsatsen till `printAddOperation()` – kräver dessutom `findParents()` [common] för att bara visa de föräldrar objektet faktiskt tillhör (kan inte tas bort från en förälder det inte är kopplat till) |
| `printRedoButton.php` | `printRedoButton($target, $visible=true)` | "Gör om"-knappen: postar `target_key`/`target_table`/`target_id` och `command=redo`, med JS-bekräftelsedialog. Se "Historik: Ångra/Gör om" ovan |
| `printRestoreEditButton.php` | `printRestoreEditButton($editId, $targetId)` | Skriver ut Återställ-knappen för en delete-edit; postar edit-id:t och ber om bekräftelse |
| `printSelectOptions.php` | `printSelectOptions($optionValues, $selectedValue=null, $preserveOrder=false)` | Skriver ut `<option>`-element för en `<select>`. Sorterar alfabetiskt om arrayen är associativ (id→namn), om inte `$preserveOrder` är satt (används av `edit`-dropdownen för att bevara kronologisk ordning trots att etiketten är `target_key`, inte datumet). **Visar texten efter sista kommatecknet i etiketten**, se begränsningar |
| `printTextarea.php` | `printTextarea($fullTarget, $configParam, $class, $label, $help=false, $sizePosts=array(), $readonly=false)` | Skriver ut ett redigerbart `<textarea>`, avkodar arraykolumner med `pgArrayToPhp()` till kommaseparerad text, bevarar storlek/scrollposition via `$sizePosts` och dolda fält, visar hjälp och eventuell multiselect-knapp. `textareaState.js` hanterar dimensionering, Tab-inmatning och scrollposition utan inline-händelsekod |
| `renderSelectedChild.php` | `renderSelectedChild(array $idPosts, array $configTables, array &$inheritPosts, array $helps, ?array $failedUpdate): void` | Renderar formuläret för valt barnobjekt (`layer`, `source`, `table`, `searchtable`, `control`, `plugin` eller generisk `print<Typ>Form()`) |
| `renderSelectedClasse.php` | `renderSelectedClasse(string $classeId, array $configTables, array &$inheritPosts, array $helps, ?array $failedUpdate): void` | Renderar vald klass med `printClasseForm()` och barnväljare för informationsgrupper, lager och tabeller |
| `renderSelectedDatabase.php` | `renderSelectedDatabase(string $databaseId, array $configTables, array &$inheritPosts, array $helps, ?array $failedUpdate): void` | Renderar vald databas med `printDatabaseForm()` och prefix-filtrerad barnväljare för scheman |
| `renderSelectedGroups.php` | `renderSelectedGroups(array $groupIdsArray, array $configTables, array &$inheritPosts, array $helps, ?array $failedUpdate): void` | Renderar kedjan av nästlade lagergrupper med `printGroupForm()` och barnväljare per nivå |
| `renderSelectedInfogroups.php` | `renderSelectedInfogroups(array $infogroupIdsArray, array $configTables, array &$inheritPosts, array $helps, ?array $failedUpdate): void` | Renderar kedjan av nästlade informationsgrupper med `printInfogroupForm()` och barnväljare per nivå |
| `renderSelectedMap.php` | `renderSelectedMap(string $mapId, array $configTables, array $groupIdsArray, array &$inheritPosts, array $helps, ?array $failedUpdate): void` | Renderar vald karta med `printMapForm()` och barnväljare för grupper, lager och kontroller |
| `renderSelectedSchema.php` | `renderSelectedSchema(string $schemaId, array $configTables, array &$inheritPosts, array $helps, ?array $failedUpdate): void` | Renderar valt schema med `printSchemaForm()` (via `metadataSelectables()`) och prefix-filtrerad barnväljare för tabeller |
| `resolveSelectedTarget.php` | `resolveSelectedTarget(string $type, string $id, array $configTables, ?array $failedUpdate, bool &$formChanged): array` | Hämtar valt objekt som full target, antingen med osparade värden från `$failedUpdate` (och sätter `$formChanged`) eller ur `$configTables` |
| `sizePosts.php` | `sizePosts($post): array` | Filtrerar `$post` till bredd-/höjd-/scrollrelaterade fält, och normaliserar `new*`-prefixade nycklar (från senaste formulärinskicket) till samma nyckelformat som de ursprungliga (`width*`/`height*`/`scroll*`) – nyare värden skriver över äldre i sammanslagningen |
| `sqlForIdChange.php` | `sqlForIdChange($renames, $configTables): array` | Bygger satserna som slutför ett id-byte: omdöpta härledda rader med historikidentitet och alla kolumner som refererar till ett omdöpt id. Objektets egen rad uppdateras av `sqlForUpdate()`. Se "Ändra id på ett objekt" |
| `sqlForOperation.php` | `sqlForOperation($operation, $child, $parent): array` | Bygger en parameteriserad UPDATE-sats som lägger till/tar bort ett barn-id ur förälderns array-kolumn; returnerar SQL och parametrar |
| `sqlForUpdate.php` | `sqlForUpdate($fullTarget, $updatePosts): array` | Bygger en parameteriserad fullständig UPDATE-sats för en target baserat på postat formulärdata; returnerar SQL och parametrar |
| `typeHelps.php` | `typeHelps($type, $helps): array` | Filtrerar den globala listan av hjälptext-id:n (`help_id`, format `<typ>:<fält>`) till de som gäller en specifik typ, och returnerar bara fältdelen. Detta är mekaniken bakom `in_array($fältnamn, $helps)`-kontrollerna i varje `print*Form`-funktion – `$helps` som skickas till de funktionerna är redan filtrerat via denna funktion i `manage.php`s entry point |
| `updatedFullTarget.php` | `updatedFullTarget($fullTarget, $updatePosts): array` | Bygger en ny full target där postade `update<Kolumn>`-fält ersätter befintliga värden. Fält som saknas i POST behåller tidigare värde; ett postat tomt värde kan rensa fältet. Array-kolumner (enligt `isArrayColumn()`/`constants/arrayColumns.php`) omsluts automatiskt med Postgres-array-syntax `{...}`. Används av `sqlForUpdate()` innan `appendUpdatedColumnsToSql()` bygger SQL-strängen |
| `updatedFromTable.php` | `updatedFromTable($dbh, $tableWithSchema): array\|false\|null` | Kontrollerar och citerar `schema.tabell`, hämtar senaste `pg_xact_commit_timestamp` och returnerar bara tidsstämpeln. `false` betyder att tabellen saknas; `null` att den saknar rader. Används av `printTableForm.php` |
| `updatePosts.php` | `updatePosts($post): array` | Filtrerar `$post` till fält vars namn börjar med `update` – detta är alla postade formulärfältvärden redo att skrivas till databasen |
| `validateUpdate.php` | `validateUpdate($updatePosts, $configTables, &$updateValid)` | Validerar **endast** fält som är markerade som "multiselectable" (`constants/multiselectables.php`) – kontrollerar att varje kommaseparerat värde som postats faktiskt existerar som ett giltigt id i motsvarande tabell. Sätter `$updateValid` (skickad by reference) och visar ett JS `alert()` vid fel. **Notera:** fält som inte är multiselectable valideras alltså inte alls av denna funktion – se begränsningar nedan |
| `viewKeywordCategorized.php` | `viewKeywordCategorized($view): array` | Filtrerar den globala listan av "tabeller som ska nyckelordskategoriseras" (`constants/keywordCategorized.php`) till bara de tabeller som är relevanta för vald `$view` (`constants/views.php`). Specialfallet `$view == 'Allt'` (eller tom) returnerar hela listan okategoriserat av vy |

**Filsystem:** läser QGIS-projektfiler (`.qgs`) direkt från disk vid
uppdatering av layer/source, samma mönster som i `info.php` och
`writeTablesForAllLayers.php`.

**Databas:** läser och skriver till praktiskt taget samtliga
konfigurationstabeller (via `configTables()` och dynamiskt genererad SQL).

## JS-filer och funktioner

**Plats:** `adm/js-functions/manage/`
**Laddas:** inline i `<script>`-taggen i `<head>`, via samma
`includeDirectory()`-mönstret som används för PHP (se ARCHITECTURE.md)

*Sorterad alfabetiskt efter filnamn.*

| Fil | Funktion | Beskrivning |
|---|---|---|
| `formChangeButton.js` | `formChangeButton()` | Lägger till en CSS-klass (`change`) på ett formulärs "Uppdatera"-knapp så fort något fält i formuläret ändras (utom dolda fält), för att visuellt signalera osparade ändringar |
| `initMessageListener.js` | `initMessageListener()` | Sätter upp en global `postMessage`-lyssnare för hela sidan. Validerar avsändarens origin (måste matcha `window.location.origin`) och att datan har rätt form innan den hanteras. Hanterar tre fall: `action:'close'` utan `targetId` (stäng topFrame, t.ex. från help.php), `action:'resize'` (justera topFrame-höjd; `read_json` och `sql_import` kan även krympa), och `targetId`+`value` (fyll i ett textarea-fält med värde från multiselect-verktyget, samt uppdatera den tillhörande multiselect-knappens `value`-attribut så nästa öppning av multiselect visar rätt förval) |
| `initResizeImages.js` | `initResizeImages()` | Registrerar en `resize`-lyssnare på `window` som anropar `onerror()` på eventuella `.resizeimg`-element (ersätter tidigare inline-`onresize` på `<body>`) |
| `manageActions.js` | `manageActions()` | Registrerar en delegerad klickhanterare för `data-manage-action`-knappar: skinbyte, informationspanelen, schema-/tabellimport, publicering, rensning av sökcachen och ombyggnad av restricted-cachen. Bekräftelser och id:n skickas som escapade data-attribut |
| `preservePageScroll.js` | `preservePageScroll()` | Initieras i `<head>` och sparar scrollpositionen vid formulärinskick via en delegerad `submit`-lyssnare. Om en positiv position väntar döljs dokumentet tills `DOMContentLoaded`, då sidan scrollas till positionen och visas; formulär riktade mot en annan browsing context sparar inte positionen |
| `resizeIframe.js` | `resizeIframe(iframe, autoResize=false)` | Anpassar iframens höjd efter innehållet. Standardläget växer bara och behåller det manuella resize-handtaget; `autoResize=true` följer både ökning och minskning och döljer handtaget |
| `textareaState.js` | `textareaState()` | Återställer textarea-scrollposition och synkroniserar storlek/scroll till dolda formulärfält; infogar tabulatortecken vid Tab utan inline-händelsekod |
| `toggleTopFrame.js` | `toggleTopFrame(type)` | Visar/döljer den delade toppmonterade iframen (`#topFrame`). Håller reda på vilken typ av innehåll som visas (global variabel `topFrame`, deklarerad i `manage.php`s inline-script) – klick på samma typ igen döljer den, klick på en annan typ byter innehåll och scrollar upp |
| `updateSelect.js` | `updateSelect(id, array)` | Fyller om en `<select>`-listas alternativ med ett nytt innehåll. Specialhantering för element vars id slutar på `Categories`: värdet sätts till det råa (understreck-separerade) kategorinamnet men visningstexten har understreck ersatta med mellanslag |

## Kommunikationsmönster: iframe ↔ huvudsida

`manage.php` bygger på ett återkommande mönster där verktyg som körs i en
iframe pratar med huvudsidan via `postMessage`. Help, info och multiselect
behåller manuell höjdreglering och växer automatiskt vid innehållsändringar.
`read_json` och `sql_import` följer innehållets höjd både uppåt och nedåt och
har inget manuellt resize-handtag.

## Checklista: lägga till en ny entitetstyp

En sammanfattning för den som vill lägga till en helt ny, enkel
entitetstyp (t.ex. en ny referenstabell liknande `keyword`/`contact`)
utan att behöva läsa alla 78 filer i `functions/manage/` i detalj:

1. **Databas:** skapa tabellen i `map_configs`-schemat med en
   `<typ>_id`-primärnyckel (se `targetIdColumn()` för specialfall som
   `proj4defs`/`code`), samt gärna `abstract`/`info`-kolumner (mönstret
   alla enkla formulär använder för hjälptexter, se `typeHelps()`).
2. **Konstanter (endast vid behov):** lägg till i `constants/arrayColumns.php`
   om något fält är en Postgres-array, i `constants/multiselectables.php`
   om ett fält ska ha en multiselect-knapp, och i `constants/views.php`/
   `constants/keywordCategorized.php` om typen ska synas i en viss vy
   eller kunna nyckelordskategoriseras.
3. **Formulärfunktion:** skapa `functions/manage/print<Typ>Form.php`.
   Följer typen "enkla mönstret" (se ovan) räcker det att kopiera en
   befintlig enkel `print*Form`-fil (t.ex. `printKeywordForm.php`) och
   byta fältnamn/etiketter. Behövs villkorlig visning (döljda fält
   beroende på annat fältvärde), se `printLayerForm.php`/
   `printServiceForm.php` för det etablerade "dölj men bevara"-mönstret
   med `printHiddenInputs()`.
4. **Koppla in i entry point:** `manage.php` härleder `$type`/
   `$typeTableName` dynamiskt från vilken knapp/vilket fält som
   postades (se `postButton()`/`focusTable()`), så själva
   dispatch-koden i `manage.php` behöver normalt inte ändras – nya
   typer upptäcks automatiskt så länge `print<Typ>Form()` finns och
   namnges enligt konventionen `print` + `ucfirst($type)` + `Form`.
5. **Hjälptexter (valfritt):** lägg till rader i `helps`-tabellen med
   `help_id` på formatet `<typ>` eller `<typ>:<fält>` (se help.md).
6. **Dokumentation:** lägg till en rad i tabellen under "Mönster: enkla
   entitetsformulär" (eller "Entitetsformulär (utökade/komplexa
   varianter)" om typen har villkorslogik) ovan i det här dokumentet.

## Begränsningar och risker

- `manage.php` delegerar kommandohantering och sidrendering till separata funktioner i `functions/manage/` (`dispatchManageCommand()`, `executeManageTransaction()`, `printManagePageStart()`, `renderSelected*()`, `printManagePageEnd()`).
- `unset($_POST, $_GET)` står överst i `manage.php`.
- `array_filter($_POST, ...)` behåller alla fält vars namn börjar med
  `update`, även tomma värden. Postade tomma konfigurationsfält rensas till
  `NULL` via `updatedFullTarget()` och `appendUpdatedColumnsToSql()`; fält
  som inte postas behåller tidigare värden. Databasens `NOT NULL`-krav gäller
  fortfarande för obligatoriska fält. Övriga tomma POST-värden filtreras bort,
  men `"0"` behålls även för urval och UI-state.
- Raderingsskyddet (`findAllParents` + `assocArrayValues`) återanvänder
  samma mönster som "Används av" i `info.php`.
- Den QGIS-baserade autoifyllnaden vid update läser `.qgs`-filer, liksom
  `writeTablesForAllLayers.php` och `info.php`. Ett ändrat QGIS-format
  kräver därför ändring på tre ställen.
- Vid databasfel i `executeManageTransaction()` byggs ett JS `alert()` via
  `buildErrorAlertJs()` (`jsonForInlineJs()`) som anger vilken åtgärd och
  objekttyp som misslyckades samt visar `pg_last_error()`-detaljer för den
  inloggade administratören.
- `initMessageListener.js` saknar null-kontroll på `multiselectButton`
  (`document.getElementById(targetId + ":multiselect")`). Saknas elementet
  kastar `getAttribute` ett `TypeError` som stoppar resten av
  händelsehanteraren.
- `initMessageListener.js` uppdaterar knappens `value` med regexen
  `/^([^:]*::[^:]*).*$/`, som förutsätter formatet
  `<textareaId>::<tabell>:<värden>`. Samma format tolkas i
  `multiselect.php`; ändras det på ena stället måste det ändras på båda.
- `formChangeButton()` letar bara efter en knapp med exakt
  `value="update"`; endast den knappen får "ändrad"-markeringen.
- Alla JavaScript-filer i en mapp laddas globalt utan namnrymder, och
  `topFrame` är en delad global variabel.
- SQL i CRUD-flödet byggs av `insertIdSql.php`, `deleteIdSql.php`,
  `sqlForUpdate.php` och `sqlForOperation.php`, som returnerar SQL med
  platshållare och separata parametrar. `manage.php` kör dem med
  `pg_query_params()` i en explicit transaktion. `markMapsChanged()` bygger
  fortfarande en sammanslagen SQL-sträng med kart-id:n.
- Target-funktioner avslutar med det gemensamma `invalidTarget()`-felet när
  target-form eller id är ogiltigt. `tableConfigs()` avslutar fortfarande med
  `exit(1)` utan meddelande för en saknad tabell i en cachad config-array.
- `hasStringKeys()` används av `printSelectOptions()` för att avgöra om
  `$optionValues` är associativ.
- `isArrayColumn()` läser `constants/arrayColumns.php` med ett
  funktionslokalt `require()`. `deleteIdSql.php` och `markMapsChanged.php`
  gör motsvarande lokala `require` av `configSchema.php`.
- `categories()` använder `"Alla"` och `viewKeywordCategorized()` använder
  `'Allt'` som hårdkodade svenska nycklar i logiken.
- `'preview'` i `printGroupForm.php` och `printLayerForm.php` är ett
  dedikerat Origo-karta-id som bara används av adminverktyget för
  förhandsgranskning, inte kartans `mapId`.
- `printHiddenInputs.php` undantar nyckeln `layerCategory` (singular) och
  nycklar som börjar med `_`. Category-fält från `categoryPosts()` namnges
  efter tabellnamnet, till exempel `layersCategory`, så undantaget
  `layerCategory` matchar inga sådana nycklar.
- `printDeleteButton.php` har ett utkommenterat block som trimmade
  `$inheritPosts` per objekttyp. Raderaknappen visas bara när
  `inheritPosts['_viewDepth'] == 1`, alltså för den första nivån av vald
  hierarki (till exempel den valda kartan, men inte en nästlad grupp längre
  ner). Det är avsiktligt: raderingskontrollen (`findAllParents()`) blockerar
  objekt som används av andra objekt, och objekt under första nivån används
  alltid av sitt överordnade objekt.
- `printFormatForm.php` har bara fälten `format_id`, `abstract` och `info`.
- `printHeadForm.php` och `printChildSelect.php` har var sin implementation
  av förkortade etiketter (prefix-strippning av föräldrans id) för
  `schemas`- och `tables`-kolumner i database-schema-table-kaskaden.
- `printHeadForm.php` blandar `<<<HERE`-block med `echo`-konkatenering och
  läser `keywordCategorized.php` med `require()` i funktionskroppen.
- `printSelectOptions.php` visar texten efter sista kommatecknet i `$label`
  (`ltrim(substr($label, strrpos($label,',')), ',')`), eller hela `$label`
  om inget kommatecken finns. Det påverkar etiketterna i alla urvalslistor
  i manage-modulen.
- Knapphelpers inuti entitetsformuläret skriver inga egna formulär:
  `printDeleteButton()` skickar via det omgivande entitetsformuläret, och
  `printInfoButton()`, `printWriteConfigButton()`,
  `printReadDbSchemasButton()`, `printReadSchemaTablesButton()`,
  `printConfigPreviewButton()`, `printExportJsonButton()` och
  `printUrlButton()` skriver inga formulär. Info, publicering och
  schema-/tabellinläsning hanteras av `manageActions.js` via data-attribut;
  delete- och historikknappar behåller korta inline-bekräftelser. Avbryt
  stoppar respektive åtgärd.
- `printTableForm.php` anropar `updatedFromTable()` (i `functions/manage/`,
  returnerar bara tidsstämpeln). `updated.php` använder
  `updatedFromTable2()`, som också returnerar `xmin` som
  sorteringsnyckel när flera tabeller jämförs.
- `printLayerForm.php` och `printServiceForm.php` bevarar värdet för
  villkorligt dolda fält med `printHiddenInputs()`, så att data inte går
  förlorad när administratören växlar mellan lägen (till exempel byter
  tjänstetyp) utan att spara emellan.
- `printUpdateForm.php` gäller entiteten "update" (uppdateringsscheman) och
  är inte kopplad till `printUpdateButton()` (spara-knappen) eller
  `sqlForUpdate()` (SQL-generering).
- **`validateUpdate()` validerar bara multiselect-fält.** Den enda
  serversidesvalideringen före ett `UPDATE` är kontrollen att kommaseparerade
  referens-id:n (för multiselect-fält som `adusers` och `adgroups`) finns.
  Alla andra fält (fritext, siffror, ja/nej-val och URL:er) skrivs utan
  kontroll av innehåll utöver kolumntypen. Kolumner av typen `json` (till
  exempel `style_config`, `options` och `clusteroptions`) valideras av
  PostgreSQL, som avvisar ogiltig JSON med ett databasfel.
- `updatedFullTarget()` bevarar lagrade värden för fält som saknas i POST.
  Ett fält som skickas med tom sträng kan fortfarande rensas.
