# Nyhetsmodul (news)

**Entry point:** `adm/news.php`
**Funktionsfiler:** `adm/functions/news/*.php`
**Stilmall:** `adm/styles/news.css`

## Syfte
Visar och hanterar nyheter/meddelanden för inloggade användare i adminpanelen.
Varje användare kan se en lista över nyheter, läsa en nyhet (markeras då som
läst), radera en nyhet ur sin egen vy (raderar inte för andra användare),
och kolla om det finns olästa nyheter.

Anropas via GET för läsande actions (`list`, `subjects`, `load`, `unread`) och
via POST med `csrf_token` för skrivande actions (`delete`, `read`). Nyhetslistan
bäddas in som iframe i inloggnings- och utloggningsvyerna i
authorization-modulen (`news.php` eller `news-loader.php`). Flera actions
returnerar rått JSON eller HTML-fragment utan layout.

## Anropas med
`news.php?action=<action>&newId=<id>&return=<fält>` (GET) respektive POST med
`action`, `newId` och `csrf_token`.

| action     | Metod | Kräver newId | Beskrivning | Svarsformat |
|---|---|---|---|---|
| `list`     | GET | Nej | Lista med new_id för alla nyheter användaren inte raderat, sorterade nyast först | JSON-array |
| `subjects` | GET | Nej | HTML-tabell: rubrik (abstract) + POST-raderaknapp med `csrf_token` per nyhet, oläst fetstilad | HTML-fragment |
| `load`     | GET | Ja | Visar/returnerar en specifik nyhet (`return=text` markerar den som läst) | HTML eller JSON, styrs av `return` |
| `read`     | POST (`csrf_token`) | Ja | Markerar nyheten som läst av användaren (400 vid fel metod eller ogiltig token) | Tom 200 |
| `delete`   | POST (`csrf_token`) | Ja | Markerar nyheten som raderad av användaren (400 vid fel metod eller ogiltig token) | Redirect till `?action=subjects` |
| `unread`   | GET | Nej | Finns olästa nyheter för användaren? | `"true"` / `"false"` som text |

`return`-parametern (kommaseparerad) styr vilka fält `load` skall svara med,
t.ex. `return=text` ger en färdig HTML-sida med nyhetstexten, medan
`return=abstract,date` ger JSON med bara de fälten. `return=all` eller
tomt ger alla fält som JSON.

## Loader-filer

`authorization/news-loader.php` gör `chdir('../adm/')` och inkluderar
`news.php`. `login()` och `displayLogout()` väljer den som nyhetsiframens
adress när formulärets action är `authorization-loader.php`.

## Beror på
**Common-funktioner** (`adm/functions/common/`, laddas explicit med `require_once` i `news.php`):
- `readAndCloseSession()` och `ensureSessionWritable()` – sessionshantering
- `generateCsrfToken()` och `validateCsrfToken()` – genererar och validerar CSRF-token för skrivande POST (`delete`/`read`)
- `escapeHtml()` – escapear attribut i `printNewsSubjects()`
- `dbh()` och `sqlQueryError()` – databasanslutning och felhantering
- `initUserLdap()`, `clearAuthSession()` och `getCookieOptions()` – (endast om `authMethod === 'ldap'`)
- `pgArrayToPhp()` och `toPgArrayLiteral()` – konverterar Postgres-arrayer (`{a,b,c}`) till/från PHP-arrayer, används av `userNews()` och `readDelete()`
- `includeDirectory()` – laddar `functions/news`

**Konstanter:**
- `constants/authMethod.php` → `$authMethod`
- `constants/configSchema.php` → `$configSchema` (databasschema)
- `constants/proxyRoot.php` → `$proxyRoot` (används för att bygga länkar/formulär-URL:er)

**Databas:** tabellen `<configSchema>.news` med kolumner
`new_id, abstract, text, date, reads (array), deletes (array)`.

**Session:** förutsätter `$_SESSION['user']['id']` är satt (inloggning sker
i auktoriseringsmodulen, se `authorization.php`).

## Filer och funktioner

*Sorterad alfabetiskt efter filnamn.*

| Fil | Funktion | Beskrivning |
|---|---|---|
| `pgNewsArray.php` | `pgNewsArray(&$dbh)` | Hämtar **alla** nyheter från databasen, oavsett användare |
| `printNews.php` | `printNews($username, $selectedNew, $return)` | Skriver ut en enskild nyhet (HTML eller JSON), markerar den som läst vid textvisning |
| `printNewsList.php` | `printNewsList($userNews)` | Skriver ut JSON-array med `new_id` för alla nyheter, nyast först |
| `printNewsSubjects.php` | `printNewsSubjects($dbh, $username, $userNews, string $csrfToken = '')` | Skriver ut HTML-tabell med rubriker + POST-formulär med `csrf_token` för radering |
| `readDelete.php` | `readDelete($dbh, $username, $selectedNew, $action)` | Parametriserat: lägger till användaren i `reads`- eller `deletes`-arrayen i databasen; accepterar bara action `read` eller `delete` |
| `selectNew.php` | `selectNew($userNews, $newId): ?array` | Plockar ut en enskild nyhet från listan via `new_id`, eller `null` om den saknas |
| `testUnread.php` | `testUnread($username, $userNews)` | Returnerar `"true"`/`"false"` om det finns olästa nyheter |
| `userNews.php` | `userNews($username, $pgNewsArray)` | Filtrerar bort nyheter som användaren själv raderat; konverterar pg-arrayer till PHP-arrayer |

## Begränsningar och risker

- `readDelete.php` binder nyhets-id och arrayinnehåll som SQL-värden.
  Kolumnnamnet väljs endast för `reads` eller `deletes`; andra action-värden
  avvisas med HTTP 400.
- `abstract` och `text` skrivs ut utan `htmlspecialchars()` i
  `printNewsSubjects.php` och `printNews.php`. Innehållet måste därför
  komma från betrodda administratörer. Det är avsiktligt: nyheterna
  innehåller HTML, visas för alla inloggade användare och skrivs bara av
  administratörer.
- Funktionsfilerna saknar `declare(strict_types=1)` och delvis typdeklarationer.
