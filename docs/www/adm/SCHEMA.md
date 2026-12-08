# Databasschema (map_configs)

Översikt över tabellerna i administrationsverktygets konfigurationsdatabas, definierade i `finalfs/initdb/060.origo.sql` (databasen `origo` skapas av `finalfs/initdb/050.postgres.sql`). Schemanamnet styrs vid körning av `constants/configSchema.php` (standard: `map_configs`).

## Konventioner

- **Primärnycklar:** De flesta konfigurationstabeller använder en textbaserad primärnyckel `<typ>_id` (`varchar`). Undantag är `proj4defs` (`code`), `edits` (`edit_id bigserial`), `object_identity` (`target_key`) och `edit_cursor` (`target_key`).
- **Array-kolumner:** PostgreSQL-arrayer (`varchar[]`, för `maps.resolutions` och `tilegrids.resolutions` `numeric[]`). Kolumnnamn som alltid behandlas som arrayer i koden listas i `constants/arrayColumns.php` (`controls`, `groups`, `infogroups`, `layers`, `proj4defs`, `exports`, `categories`, `adusers`, `adgroups`, `tables`, `resolutions`, `keywords`, `css_files`, `js_files`, `formats`, `reads`, `deletes`, `plugins`, `searchtables`, `fields`).
- **Tabellalias:** Kolumnen `layers.exports` refererar till `layers` via `constants/tableAliases.php`.
- **JSON och geometri:** `json`/`jsonb`-kolumner valideras av PostgreSQL. `maps.extent`, `proj4defs.projectionextent` och `tilegrids.extent` använder PostgreSQL-typen `box`; `maps.center` använder `point`.

## Kärnkonfiguration (Origo)

| Tabell | Primärnyckel | Array-kolumner | Viktiga relationer och innehåll |
|---|---|---|---|
| `maps` | `map_id` | `controls`, `resolutions` (`numeric[]`), `proj4defs`, `groups`, `layers`, `keywords`, `plugins`, `css_files`, `js_files` | Publicerbara kartor. Kopplar till `footers` (`footer`), `tilegrids` (`tilegrid`), `controls`, `plugins`, `groups`, `layers`. Flaggan `changed` markerar om kartan behöver skrivas om med `writeConfig.php`. |
| `groups` | `group_id` | `groups`, `layers`, `keywords` | Lagerträdsgrupper (kan nästla andra `groups` och innehålla `layers`). |
| `layers` | `layer_id` | `adusers`, `adgroups`, `layers`, `exports`, `tables`, `keywords` | Kartlager. Kopplar till `sources` (`source`), `contacts` (`contact`), `origins` (`origin`), `updates` (`update`), samt JSON-konfiguration (`attributes`, `style_config`, `clusteroptions`, `clusterstyle`, `drawtools`). |
| `sources` | `source_id` | `tables` | Datakällor (t.ex. QGIS-projekt via `file`). Kopplar till `services` (`service`), `tilegrids` (`tilegrid`) och `contacts` (`contact`). |
| `services` | `service_id` | `formats` | Karttjänster (`base_url`, `type`, `restricted`). |
| `controls` | `control_id` | – | Origo-kontroller med `options` (`json`), `css`, `js`, `onload`. |
| `plugins` | `plugin_id` | `css_files`, `js_files` | Origo-plugins med `css`, `js`, `onload` och externa tillgångsfiler. |
| `footers` | `footer_id` | – | Sidfötter (`img`, `url`, `text`). |
| `proj4defs` | `code` | – | Projektionsdefinitioner (`projection`, `projectionextent` `box`, `alias`). |
| `tilegrids` | `tilegrid_id` | `resolutions` (`numeric[]`) | Rutnätsdefinitioner (`extent` `box`, `minzoom`, `tilesize`, `alignbottomleft`). |

## Metadata, informationsförvaltning och systemstöd

| Tabell | Primärnyckel | Array-kolumner | Syfte |
|---|---|---|---|
| `classes` | `classe_id` | `infogroups`, `layers`, `tables` | Toppnivå i vyn Informationsförvaltning. |
| `infogroups` | `infogroup_id` | `infogroups`, `layers`, `tables` | Nästlade informationsgrupper under `classes`. |
| `databases` | `database_id` | – | Externa PostgreSQL-databaser (`connectionstring`, `usepconnect`). |
| `schemas` | `schema_id` | `keywords` | Databasscheman (`<database_id>.<schema>`), kopplar till `contact`, `update`, `origin`. |
| `tables` | `table_id` | `keywords` | Databastabeller (`<schema_id>.<table>`), kopplar till `contact`, `update`, `origin`. |
| `contacts` | `contact_id` | – | Kontaktpersoner/enheter (`name`, `email`, `web`). |
| `origins` | `origin_id` | – | Datakällors ursprung (`name`, `email`, `web`). |
| `updates` | `update_id` | – | Uppdateringsintervall och metod (`"interval"`, `method`, `name`). |
| `keywords` | `keyword_id` | – | Nyckelord som används för kategorisering i `manage.php`. |
| `formats` | `format_id` | – | Tillåtna utdataformat (refereras av `services.formats`). |
| `exttools` | `exttool_id` | – | Externa verktygslänkar (`url`) i Verktyg-vyn. |
| `helps` | `help_id` | – | Hjälptexter som visas via `help.php` (`<typ>:<fält>` eller generella). |
| `skins` | `skin_id` | – | Färg- och typsnittsteman (CSS-variabler) för admingränssnittet. |

## Sök

| Tabell | Primärnyckel | Array-kolumner | Syfte |
|---|---|---|---|
| `searchmodels` | `searchmodel_id` | `searchtables` | Sökmodeller som grupperar en eller flera `searchtables` (`"limit"`, `liverows`). |
| `searchtables` | `searchtable_id` | `fields` | Sökbara tabeller (`"table"`, `searchfield`, `titlefield`, `geometryfield`, `gidfield`, `mode`, `ttl`, `"limit"`, `sortmode`). |

## Behörighet, karttillstånd och nyheter

| Tabell | Primärnyckel | Array-kolumner | Syfte |
|---|---|---|---|
| `adusers` | `aduser_id` | `adgroups` | Cachade AD/Entra-användare (`name`, `email`, `lastlogin`, `company`, `department`). |
| `mapstates` | `mapstate_id` | – | Sparade karttillstånd (`state` `json`, `created`, `lastuse`, `preserve`, `mapurl`). |
| `news` | `new_id` | `reads`, `deletes` | Administratörsnyheter (`abstract`, `text`, `date`). Varje användares läs- och raderingsstatus sparas genom att användarnamnet läggs till i `reads` respektive `deletes`. |

## Historik, ångra/gör om och återställning

Historiken i `manage.php` (se `manage.md`) bygger på tre samverkande tabeller med främmande nycklar:

| Tabell | Primärnyckel | Viktiga kolumner | Relationer |
|---|---|---|---|
| `object_identity` | `target_key` | `target_table`, `target_id`, `created_at`, `updated_at` | Unik kombination `(target_table, target_id)`. Ger ett stabilt `target_key` (`<typ>:<id>`) även när ett objekt byter id. |
| `edits` | `edit_id` (`bigserial`) | `target_key`, `target_table`, `target_id`, `date`, `action`, `changed_by`, `before_data` (`jsonb`), `after_data` (`jsonb`) | `target_key` → `object_identity(target_key)` (`ON UPDATE CASCADE ON DELETE CASCADE`). Lagrar före-/efter-snapshots för `create`, `update`, `delete`, m.fl. |
| `edit_cursor` | `target_key` | `current_edit_id`, `can_undo`, `can_redo`, `updated_at` | `target_key` → `object_identity(target_key)` (`ON UPDATE CASCADE ON DELETE CASCADE`), `current_edit_id` → `edits(edit_id)` (`ON UPDATE CASCADE ON DELETE SET NULL`). Pekar ut aktuell historikposition per objekt för ångra/gör om. |
