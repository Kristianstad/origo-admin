---
name: verify-changes
description: 'Verifiera ändringar i Origo-admin-repot innan de avslutas eller committas: PHP-syntax (php -l), LF-radslut, saknad slutradbrytning och git diff --check. Använd när en uppgift ska avslutas, före commit, eller när användaren ber om lint, verifiering eller kontroll av ändringar.'
---

# Verifiera ändringar

Kontrollerar alla ändrade och nya filer i arbetsytan. Ersätter inte körning av gränssnittet eller databasen; redovisa vad som inte kunde kontrolleras.

## Procedur

1. Kör skriptet för ändrade och nya filer från repots rot:
   `php .agents/skills/verify-changes/scripts/verifyChanges.php`
   Om `php` inte finns i `PATH`, hitta den körbara filen (på Windows till exempel under `%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.*`) och kör skriptet med den.
2. Kör repots snabba lokala CI-kontroller när kod, dokumentation eller konventioner berörs:
   - `php tests/unit.php` (beroendefria enhetstester)
   - `php tests/checkConventions.php` (LF, slutradbrytning, JS-syntax och filstrukturregler)
   - `php .agents/skills/docs-sync-audit/scripts/docsDrift.php` (dokumentationsdrift)
   - PHPStan (`phpstan analyse --no-progress`) om `phpstan` eller `phpstan.phar` finns lokalt
3. Rätta alla `FEL`. `verifyChanges.php` kontrollerar PHP-syntax (och JavaScript om `node` finns), att textfiler har LF-radslut samt `git diff --check` och `git diff --cached --check`.
4. Nya filer som skrivits med CRLF kan normaliseras med `--fix-new-eol`. Befintliga filers radslut ändras aldrig av skriptet; ändra dem inte på annat sätt än via `.gitattributes`.
5. Varningar om saknad slutradbrytning kommer ofta från en formatterare. Lägg till avslutande radbrytning i ändrade filer, eller återställ filer som annars inte ändras.
6. Redovisa kontroller som hoppades över eller inte gick att köra (till exempel `tests/smoke.php` mot PostgreSQL eller webbläsarkontroll).

## Tips för PowerShell

Skicka inte PHP-kod med citattecken via `php -r`. Lägg koden i en temporär fil eller kör den base64-kodad: `php -r "eval(base64_decode('...'));"`.
