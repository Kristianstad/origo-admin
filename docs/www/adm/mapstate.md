# Mapstate-modul (mapstate)

**Entry point:** `adm/mapstate.php`
**Funktionsfiler:** `adm/functions/mapstate/*.php`

## Syfte
Ett stateless JSON-API för att spara och återläsa karttillstånd (state) i en
Origo-karta, identifierat med ett genererat UUID. Tillståndet gör det möjligt
att dela länkar till en specifik kartvy (kolumnen `mapurl`). Gamla, oanvända
tillstånd rensas automatiskt vid varje anrop.

**OBS:** till skillnad från news-modulen finns **ingen inloggnings- eller
sessionskontroll** i denna fil. Endpointen är avsedd för den publika kartan;
CORS-ursprung styrs av `constants/allowedOrigins.php` via `sendCorsHeaders()`
(standard `['*']`). Om listan begränsas svarar `mapstate.php` med `403` på
`POST` (och `OPTIONS`) från ursprung som inte är tillåtna.

## Anropas med
Rent REST-liknande API, ingen `action`-parameter:

| Metod | Parametrar | Beskrivning | Svar |
|---|---|---|---|
| `POST` | JSON body (högst 1 MB, godtyckligt state-objekt) | Skapar ett nytt karttillstånd (403 om `Origin` ej är tillåtet, 413 om body > 1 MB) | `{"mapStateId": "<uuid>"}` |
| `GET`  | `?mapStateId=<uuid>` | Hämtar ett sparat karttillstånd | Rått JSON-innehåll (state) |
| `OPTIONS` | – | CORS-preflight | Tom 200 (403 vid otillåtet `Origin`) |
| annat | – | – | 405 `{"error": "Metod ej tillåten"}` |

Felsvar (400/403/404/413/500) returneras alltid som `{"error": "..."}`.

## Loader-filer

`mapstate/mapstate-loader.php` gör `chdir('../adm/')` och inkluderar
`mapstate.php`. Loadern är värdet för `serviceEndpoint` i kontrollen
`sharemap#1` (`060.origo.sql`) och i `demokarta/index.json` och
`preview/index.json`.

## Beror på
**Common-funktioner** (`adm/functions/common/`):
- `dbh()` – öppnar databasanslutning
- `sendCorsHeaders()` – skickar CORS-headers enligt `constants/allowedOrigins.php`

**Konstanter:**
- `constants/allowedOrigins.php` → `$allowedOrigins` (läses av `sendCorsHeaders()`)
- `constants/mapstateMaxUnused.php` → `$mapstateMaxUnused` (antal dagar innan
  ett oanvänt state städas bort, se `cleanupOldMapStates`)
- `constants/configSchema.php` → `$configSchema` (läses internt av
  `getMapStatesTable()`, med fallback till `'public'` om ej satt)

**Databas:** tabellen `<configSchema>.mapstates` med kolumner
`mapstate_id, state, created, lastuse, mapurl, preserve`.
(`preserve`-kolumnen förhindrar att en post städas bort av cleanup. Den
satts inte i denna modul utan i manage-modulen via fältet "Rensas ej" i
`printMapstateForm()`.)

## Filer och funktioner

*Sorterad alfabetiskt efter filnamn.*

| Fil | Funktion | Beskrivning |
|---|---|---|
| `cleanupOldMapStates.php` | `cleanupOldMapStates($dbh, int $days): void` | Tar bort mapstates som är äldre än `$days` och oanvända, eller >30 dagar gamla och aldrig använda – om inte `preserve` är satt. Körs på **varje** request |
| `createMapState.php` | `createMapState($dbh): never` | Läser JSON från request body (max 1 MB), genererar ett UUID v4 med `random_bytes()`, sparar i databasen, svarar med `mapStateId`. Avslutar alltid med `exit` |
| `getMapStatesTable.php` | `getMapStatesTable($dbh): string` | Bygger (och cachar statiskt) det fullt kvalificerade, escapade tabellnamnet `schema.mapstates`. Delas av övriga funktioner i modulen |
| `retrieveMapState.php` | `retrieveMapState($dbh): never` | Validerar `mapStateId`, uppdaterar `lastuse`, hämtar och returnerar sparat state. Avslutar alltid med `exit` |
| `updateLastUse.php` | `updateLastUse($dbh, string $id): void` | Sätter `lastuse = NOW()` för ett givet id |
| `validateMapStateId.php` | `validateMapStateId(string $id): bool` | Validerar att id matchar UUID-formatet via regex |

## Begränsningar och risker

- **Ingen inloggningskontroll och öppen standard-CORS** (`allowedOrigins = ['*']`)
  är avsiktligt för enkel driftstart: den publika kartan ska kunna spara och
  läsa tillstånd utan inloggning. Begränsa `constants/allowedOrigins.php` i
  produktion för att hindra `POST` från obehöriga ursprung.
- `retrieveMapState.php`, `updateLastUse.php` och `createMapState.php`
  binder värden med `pg_query_params()`. `retrieveMapState()` validerar id:t
  med `validateMapStateId()` före anropet; `updateLastUse()` validerar inte
  själv och ska därför bara anropas med ett validerat id. `cleanupOldMapStates()`
  binder även åldersgränserna.
- `mapstate.php` anropar `pg_close($dbh)` efter OPTIONS-svar även om
  `dbh()` skulle ha misslyckats.
- Filerna i `functions/mapstate/` saknar `declare(strict_types=1)`;
  typdeklarationerna är därför inte strikta.
