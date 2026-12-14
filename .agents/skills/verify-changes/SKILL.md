---
name: verify-changes
description: 'Verify changes in Origo-admin before finishing or committing (verifiera ändringar, lint, kontroll): PHP syntax (php -l), LF line endings, trailing newlines, and git diff --check. Use before finishing a task, before commit, or when asked to lint/verify.'
---

# Verify Changes

Checks all modified and new files in the working tree. Does not replace UI or database testing; report what could not be verified.

## Procedure

1. Run from repo root:
   `php .agents/skills/verify-changes/scripts/verifyChanges.php`
   If `php` is not in `PATH`, locate the binary (on Windows, e.g. under `%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.*`) and invoke it directly.
2. Run the repo's fast local CI checks whenever code, docs, or conventions are touched:
   - `php tests/unit.php` (dependency-free unit tests)
   - `php tests/checkConventions.php` (LF, trailing newlines, JS syntax, file-structure rules)
   - `php .agents/skills/docs-sync-audit/scripts/docsDrift.php` (doc drift)
   - `phpstan analyse --no-progress` if `phpstan` or `phpstan.phar` is available locally
3. Fix all `FEL` errors. `verifyChanges.php` checks PHP syntax (and JS if `node` is present), LF line endings, `git diff --check`, and `git diff --cached --check`.
4. Normalize newly created CRLF files with `--fix-new-eol`. Existing files' line endings are never altered by the script; only change them via `.gitattributes`.
5. For missing-trailing-newline warnings: add a trailing newline to files you are already editing, or revert files that have no other changes.
6. Report any skipped or unavailable checks (e.g. `tests/smoke.php` against PostgreSQL or browser verification).

## PowerShell Tip

Do not pass quoted PHP code via `php -r`. Use a temp file or base64: `php -r "eval(base64_decode('...'));"`.
