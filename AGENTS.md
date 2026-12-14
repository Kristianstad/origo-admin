# Development and AI Agent Instructions

Durable repository context and working conventions for contributors and AI agents working on Origo-admin. This is a starting point, not a replacement for module docs. Keep it updated when architecture or workflows change; do not include secrets, chat logs, or temporary debugging notes. Keep `AGENTS.md` and `.agents/skills/*/SKILL.md` in concise English, preserving Swedish trigger keywords in skill `description` fields and repo-specific Swedish terms.

## Project Overview

- Builds the Origo administration tool and its Docker image. See `docs/www/adm/OVERVIEW.md` and `docs/www/adm/ARCHITECTURE.md` for runtime structure and modules, and `Dockerfile` for current runtime dependencies.
- Module docs in `docs/www/adm/` are the canonical reference for local flows and behavior.
- Keep the Docker build context minimal via `.dockerignore` (exclude dev files without ignoring build inputs or runtime files).
- Based on [Secure and Minimal](https://github.com/Kristianstad/secure_and_minimal) (SaM) via the `nginx` and `origo` base images. In `Dockerfile`, edit only `ARG` and `ENV` blocks—never blocks marked `Generic template (don't edit)`. `ALPINE_VERSION` selects SaM tags. SaM behavior cannot be verified locally; read its README before changing build or startup steps.
- `finalfs/` is copied to the image root (`finalfs/www` -> `/www`). Startup has stages 1–3; this repo owns only stage3 (`finalfs/start/stage3/`, run in filename order via 3-digit prefixes) and custom functions in `finalfs/start/functions/`. Stage3 scripts run as root with reduced capabilities and inherit variables/SaM functions from stage2 (see each script's header comment).
- Runtime configuration uses `VAR_*` environment variables (SaM strips all others at startup). `VAR_*` names ending in `_DIR` or `_FILE` are treated as paths and created automatically.
- The main process runs as `VAR_LINUX_USER` (`postgres`) with no capabilities. Declare new executables and writable paths in `Dockerfile` (`EXECUTABLES`, `STARTUPEXECUTABLES`, `LINUXUSEROWNED`, `GID0WRITABLES`) or via path `VAR_*` rules.

## Goals and Scope

- Keep reference docs accurate so developers and AI can work in a single module without reading the whole codebase. Verify docs against code before editing; distinguish verified code from external integrations absent from this repo.
- Simplify code incrementally into small, cohesive, generic functions with clear flows and helpful abstractions. Avoid new PHP globals; pass dependencies via parameters, return values, or a context array.
- Keep changes strictly within the requested scope: no unrelated cleanup and no unrequested public contract or schema changes.
- **Avoid the XY problem:** Identify the real underlying goal and verify assumptions independently before following a proposed approach. Critically evaluate user suggestions; if a suggestion is flawed—even when insisted upon—politely explain why and stay focused on the right solution rather than complying just to please.

## Workflow

1. Locate the code that owns the behavior (entry point, helper, stylesheet, or DB function).
2. Read immediate callers and the module's reference doc before changing a public flow.
3. For complex, multi-file, or ambiguous tasks, briefly restate the goal, scope, key assumptions, and planned approach before editing code; wait for confirmation when requirements are unclear or involve trade-offs (skip for small, straightforward changes).
4. Update matching module docs (`docs/DOCUMENTATION_GUIDE.md`) in the same change whenever behavior changes or is clarified. Keep existing file-header comments (purpose, flow, dependencies) in sync; do not add boilerplate headers to files that lack them.
5. Make the smallest change that meets the request. Preserve existing APIs, POST names, `command` values, hidden fields, and confirmations unless explicitly asked to change them.
6. Validate before finishing (`.agents/skills/verify-changes/SKILL.md`). Only commit/push when explicitly requested (`.agents/skills/commit-push/SKILL.md`).

## Code Conventions and Security

- Follow local style; avoid broad reformatting or unrelated refactoring.
- Write all comments in PHP and JavaScript files in English.
- Use parameterized SQL values. Validate or allow-list dynamic table and column names.
- Prefer parameter and return types on new/changed functions, but omit them if they hinder simplification or generalization. DB values are strings or `NULL`, so use nullable types or `mixed` as needed. Use `declare(strict_types=1)` in new files and pure helpers, not in entry points or files mixing HTML and DB data.
- Name PHP helpers in `camelCase`. Indent PHP, JS, and CSS with 4 spaces (`.editorconfig`; see `.agents/skills/indent-normalize/SKILL.md`).
- **File structure** (enforced by `tests/checkConventions.php`; details/exceptions in `ARCHITECTURE.md` section "Strukturregler"):
  - Each helper lives in its own file matching the function name: PHP in `functions/<main>/` or `functions/common/`; JS in `js-functions/<main>/` or `js-functions/common/`.
  - A main file may only use helpers from its own folder, `common`, and server Composer packages.
  - Each file in `constants/` contains exactly one variable definition matching the filename (comments allowed). Document new/changed constants in `docs/www/adm/constants.md` (checked by `docsDrift.php`; also in `README.md` if env-configurable) and add them to `phpstan.neon` if loaded via relative `require`.
- Use `.agents/skills/poka-yoke/SKILL.md` to audit new entry points, forms, or input handling.
- Preserve escaping and same-origin checks for `postMessage`. Follow existing form structure; never nest HTML `<form>` elements.
- Prefer `json_encode()` and existing helpers. Check `ARCHITECTURE.md` and module docs for local include, target, and POST patterns.
- Treat user text as UTF-8 and use multibyte-safe functions (see `docs/www/adm/common.md`).
- Text files always use LF line endings, including on Windows (via `.gitattributes`). Startup scripts in `finalfs/start/` run on Alpine and break on CRLF. Never change existing files' line endings except via `.gitattributes`.
- **Trust model:** Admins are trusted and deployers restrict access to `/adm`. Admin-authored HTML (help texts, news) is therefore output unescaped, and connection strings are stored in plaintext. Data from other sources (query parameters, public endpoints, imported data) must still be escaped and validated.

## History, Schema, and UI

- **History & Schema:** Read `docs/www/adm/manage.md` before changing history, snapshots, restore, target mapping, or snapshot form fields; verify current schema and call flow in code.
- **UI, JS & CSS:** Do not put non-trivial or reusable JS in PHP strings, heredocs, or HTML attributes; place named functions in `js-functions/<module>/`. Read `docs/UI_CONVENTIONS.md` before changing buttons, forms, stylesheets, JS, or iframe (`topFrame`) flows.

## Verification

- Run local checks per `.agents/skills/verify-changes/SKILL.md` (`verifyChanges.php`, `tests/unit.php`, `tests/checkConventions.php`, `docsDrift.php`, and local PHPStan if installed).
- For UI changes, verify the browser flow and stylesheets. For DB behavior, use Docker with `compose.dev.yml` to run `tests/smoke.php` and the UI.
- CI (`.github/workflows/ci.yml`) runs `php -l`, `tests/checkConventions.php`, `docsDrift.php`, `tests/unit.php`, PHPStan (`phpstan.neon`, level 3), and PostgreSQL `tests/smoke.php` (import, CRUD, undo/redo, `writeConfig.php`, `news.php`, `mapstate.php`).
- Use `.agents/skills/docs-sync-audit/SKILL.md` for doc audits and `.agents/skills/test-gap-audit/SKILL.md` for test-gap mapping.
- Report any checks that could not be run; editor diagnostics do not replace runtime checks.

## Reference Documentation

- `docs/DOCUMENTATION_GUIDE.md` – rules for writing/updating docs (reference docs, not changelogs).
- `docs/UI_CONVENTIONS.md` – UI, JS, CSS, and iframe conventions.
- `docs/www/adm/OVERVIEW.md` – module map.
- `docs/www/adm/ARCHITECTURE.md` – shared architecture patterns and target model.
- `docs/www/adm/SCHEMA.md` – config DB tables, primary keys, array columns, and history relations.
- `docs/www/adm/manage.md` – CRUD flows, form builders, POST commands, undo/redo, and restore.
- Other `docs/www/adm/*.md` – module details (e.g. `authorization.md`, `read_json.md`, `writeConfig.md`, `multiselect.md`).
- `docs/DEVELOPMENT_PLAN.md` – planned improvements; put deferred ideas here (not in module docs) and remove completed items.
