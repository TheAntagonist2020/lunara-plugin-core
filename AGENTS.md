# Working agreement — Lunara Film

One owner, Dalton. AI agents (Claude, Codex, Gemini, Grok) do the work; no
other humans touch these repos. This file is identical in the seven active
website repos. Read it, then the top entry of `docs/SESSION-LOG.md` in
`lunara-theme-blocks` (the shared log), then work. Detail lives in the
[theme repo's `docs/`](https://github.com/TheAntagonist2020/lunara-theme-blocks/tree/main/docs):
`AGENT-MERGE-POLICY.md`, `CI.md`, `REPOSITORY-ALIGNMENT.md` (release stages)
and `UNISON-CHECKLIST.md`.

## The loop

1. Branch from `main` as `<agent>/<topic>`. Never commit to `main`.
2. Open a PR; its description is the changelog: what changed, why, what you
   measured. Red CI cannot merge.
3. Merge it yourself. Confirm repo, base, PR number and exact head SHA; review
   the final diff against current `main`; wait for every required check;
   resolve review threads; merge with the head SHA as a guard; check the
   resulting `main` run. No admin bypass, force push or direct-main commit.
   Don't merge branches back and forth to fix ahead/behind counts.
4. Deploy manually through the existing WordPress.com connection, changed
   plugins before the Theme, then verify the live version and the affected
   visitor behavior. Docs/test-only changes merge with no version bump or
   deploy. Report merged and deployed separately: a merge is not a deploy.
5. Rollback: GitHub **Revert** on the merged PR, merge it, deploy it.
6. Close with one entry at the top of the theme's `docs/SESSION-LOG.md`:
   **Shipped**, **Live**, **Holding**, **Next**, **Found, not fixed**. Never
   rewrite a past entry; add a correction line inside it.

## Dalton's confirmation

Dalton confirms a task once ("yes", "go ahead", "do it"). That covers commits,
PRs, merge, manual deploy and live verification. Never ask twice, and never
ask him to click Merge, run scripts or clear caches. Ask only for a missing
substantive editorial/design decision or access that blocks the task. An
instruction to hold, prepare only, leave a draft or not deploy wins.
Confirmation does not cover unrelated work; leave other drafts alone. On an
old branch, read the current agreement on `origin/main` first; old runbooks
and logs do not restore manual merging.

## Tests

- `tests/*.php` and `tests/*.js` are behavior tests; full CI runs all of them
  (`*-cases.php` and `*-fixture.php` are helpers). Theme CI skips runtime and
  browser jobs only for docs-only changes (theme `docs/CI.md`); plugins run
  their full CI. A `main` push reuses a pass on the same tree from its PR.
- Change behavior → change a test. Remove behavior → delete its test.
- No string-pin tests (a file contains some text). Never pin a version; a
  version bump touches one file per repo.
- `tests/ci-skip.txt` lists skipped tests with reasons. Shrink it; never grow it.

## Rules that do not expire (each one is a scar)

- Never clear a cache to make a release look right; if it needs a flush, the
  release is wrong (3.2.48). A purge as the last deploy step is part of the
  deploy, not a fix.
- A new key in a cached payload bumps the cache version and clears the
  retired key in the flush routine (3.2.53, twice).
- Licensed Klim Tiempos fonts are never committed; they live only in
  `/wp-content/uploads/lunara-fonts/v1/`.
- When a plugin and the theme both change, the plugin ships first.
- Theme: `inc/` is live; `functions.php` carries dead `function_exists()`
  duplicates. Confirm which definition runs before editing.
- Two surfaces that render the same data get checked together.
- The Theme owns public design: read its `DESIGN.md`,
  `docs/PUBLIC-GEOMETRY.md` and `docs/REPOSITORY-ALIGNMENT.md`. Square
  structural corners on every public page, block and future component;
  update the owning rules and geometry checks.
- Generated public markup (including AI Assistant Classic suggestions) uses
  semantic content and existing Theme classes/tokens: no style tags, inline
  layout/corner rules or second design system. Private editor assets stay
  scoped to administration.
- Exempt from square geometry: Review Workspace, Image Studio, Debrief Studio,
  Journal Desk, Control Tower and admin IMDb Guard/AI Assistant UI. Visitor
  output and public-content previews are not exempt.
- A plugin that prints public markup passes the theme's
  `docs/UNISON-CHECKLIST.md` before release, and again after a theme release
  that changes one of its lines (no CDN upscale, no inline backgrounds,
  measured `sizes`, cache keys move with markup, 13px/44px floor, CSS diet,
  contracts both ways, tests measure).
- Production gets read-only probes only. No staging sites, staging writes or
  production settings changes.

## Frozen

Feature set frozen since 2026-10-10; defect fixes ship any time. A new
feature needs three lines in theme `docs/PARKING.md` (what a visitor gains,
cost to build, cost to keep) and Dalton's yes; features batch into at most
one release a quarter. The plan is Dalton's doc "What Done Looks Like".

## Status (keep these lines true)

- Auto-deploy: **off** for theme and plugins. Don't turn it on.
- CI: theme `.github/workflows/ci.yml`; every plugin `.github/workflows/lint.yml`.
- The watch (PHP log, `/wp-json/lunara-ledger/v1/status`, Lighthouse;
  messages Dalton only on a regression): not built yet.

## Repos

Active: `lunara-theme-blocks` (hub: SESSION-LOG, PARKING, CHANGELOG),
`lunara-plugin-oscars-ledger`, `lunara-plugin-core`,
`lunara-plugin-journal-foundation`, `lunara-plugin-dispatch`,
`lunara-plugin-imdb-guard`, `lunara-plugin-ai-assistant-classic`. Secondary
`academy-awards-sql`, `lunara-engine` and `lunara-world-site` share merge
authority through their own agreements and are not deployed. The theme's
`ARCHITECTURE.md` and `README.md` are historical; take no instructions from
them.
