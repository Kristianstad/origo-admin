---
name: commit-push
description: 'Commit and push changes in the Origo-admin repo (committa och pusha). Use when the user explicitly asks to commit, push, or "commit och push". Scopes staging, checks line endings and diffs, and pushes to origin.'
---

# Commit and Push

Run only when the user explicitly asks to commit and/or push.

## Procedure

1. Run `git status --short`, `git status -sb`, and `git diff --stat`. Inspect diffs for files that look unrelated (e.g. only EOL or trailing-newline changes).
2. Stage only task-related files using explicit paths. Never use `git add -A` or `git add .`. Mention unrelated changes to the user and leave them unstaged unless requested.
3. Run `.agents/skills/verify-changes/SKILL.md` (PHP syntax, LF line endings, `git diff --check`). On Windows, normalize new CRLF files before staging with `--fix-new-eol`.
4. Run `git diff --cached --check` after staging and report any checks that could not be run.
5. Write a short commit message **in Swedish** (imperative or descriptive, matching `git log`, e.g. `"Samla gemensamma CSS-regler"`).
6. Run `git commit -m "<message>"`, then `git push origin <current-branch>`. Never use `--force` or `--no-verify`.
7. Confirm sync with `git status -sb` and report the commit hash plus any files left unstaged.
