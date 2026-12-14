---
name: indent-normalize
description: 'Check and normalize indentation to 4 spaces in PHP, JS, and CSS in Origo-admin (normalisera indentering, städa upp, enhetlig stil, tabbar och mellanslag). Use after adding files or before a formatting commit. Read-only without --fix; preserves strings, heredocs, and inline HTML and verifies PHP tokens stay unchanged.'
---

# Normalize Indentation

Standard: 4 spaces per level in PHP, JS, and CSS (`.editorconfig`), top-level PHP in column 1 after `<?php`, and trailing LF newline. The script converts leading tabs to spaces, removes extra base indentation in pure PHP files, and adds missing trailing newlines without altering line length, EOL style, or other formatting.

## Rules

- Always run without `--fix` first and report the scope. Indentation changes touch many lines and pollute `git blame` if mixed with other work.
- Put formatting changes in a dedicated commit with no functional changes; stage explicit paths per `.agents/skills/commit-push/SKILL.md`.
- Check `git status --short` first; skip files with unrelated pending changes you do not intend to include.
- Skip third-party and demo files (`plugins`, `demokarta`, `preview`, `img`); do not modify them.
- Indentation inside strings, heredocs, and inline HTML is content and left untouched (reported as protected lines). Edit those manually only if output is unaffected.

## Procedure

1. Check: `php .agents/skills/indent-normalize/scripts/normalizeIndent.php [path ...]`
   Defaults to `finalfs/www` and `.agents`. (See `.agents/skills/verify-changes/SKILL.md` if `php` is not in `PATH`.)
2. Fix: re-run with `--fix`. For PHP, the script compares token streams before/after (ignoring whitespace/comments) and refuses to write if tokens change or parsing fails.
3. Run `.agents/skills/verify-changes/SKILL.md` and verify `git diff -w --stat` is empty for the normalized files.
4. Check the browser flow if an environment is available; the script cannot verify rendered output.

## Limitations

- JS files with multiline template literals (backticks across newlines) are skipped and reported.
- Files already using spaces are not modified; non-4-space widths (e.g. 2 spaces) and continuation alignment are not fixed.
- Protected lines in strings/heredocs may retain tabs (`.editorconfig` does not affect them).
