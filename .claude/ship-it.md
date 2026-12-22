# ship-it profile — Workumi

Project-management platform (Project → WorkOrder → Task/Deliverable) with a web
app, a REST API and MCP tools over the same data. Team/project visibility rules
are cross-cutting; the API and MCP surfaces drifting more permissive than the web
app is the recurring failure.

**Stack:** Laravel · Inertia v2 + React 19 · Radix UI · Tailwind v4 · Wayfinder ·
Pest · Pint · tsc + vitest

**CI:** two workflows in `.github/workflows/` — **`linter`** (lint.yml) and
**`tests`** (tests.yml). Both must pass. The previous ship-it skill called these
`ci` and `quality`; resolve the real names against `gh pr checks` rather than
trusting either list.

## Branch and PR policy

- Feature branch required; not `main` (`git switch -c <type>/<short-name>`).
- **Rebase or merge `origin/main` first.** This repo moves fast and parallel work
  lands directly on `main`. `git fetch origin` and check
  `git log HEAD..origin/main` before anything else — a conflicted PR cannot run
  CI at all, because `pull_request` workflows execute against a merge ref GitHub
  can't build. If `gh pr checks` reports *no checks at all*, the PR is almost
  certainly conflicted — check `mergeable` before assuming CI is broken.
- Scope from `git diff origin/main...HEAD` plus staged/unstaged/untracked.
- PR base: **always `main`.** `git push -u origin <branch>` then
  `gh pr create --base main`. The repo squash-merges as `Title (#NN)`.
- **Do not merge unless the user asks.** `gh pr merge` is permission-gated in
  this environment; if it is denied, stop and hand the decision back rather than
  routing around it (e.g. by merging locally and pushing to `main`).

## Format

`vendor/bin/pint --dirty --format agent`

**Never run bare `pint --test`** — it reports ~130 files of pre-existing repo-wide
style debt that is not yours. To check only your work, guard against an empty file
list: given no paths, Pint scans the whole repo and you get that noise back.

```bash
FILES=$(git diff --name-only origin/main -- '*.php')
[ -n "$FILES" ] && vendor/bin/pint --test --format agent $FILES || echo "no PHP changed"
```

## Static analysis and frontend gates — only if `resources/js` changed

- `php artisan wayfinder:generate` **first** if you added or renamed routes —
  `resources/js/actions` is gitignored and generated, so imports won't resolve.
- `npm run types` (`tsc --noEmit`). There is a **pre-existing error baseline**, so
  a raw count means nothing. Diff the error *sets* against `main`: stash, run,
  unstash, run, `comm -13`. **Zero new errors is the bar.**
- `npx vitest run resources/js/<area>`. Some suites fail on `main` already —
  compare before claiming a regression.
- `npm run build` if you want the dev site to reflect the change.

## Tests

- Runner: **Pest.** Feature tests by default; use factories and their custom
  states.
- Affected: `php artisan test --compact --filter=<Name>`.
- Then run the **full suite** — this codebase's rules are cross-cutting and a
  policy change routinely breaks fixtures elsewhere: `php artisan test --compact`.
- **Watch for fixtures that build users with `User::factory()` alone.** Those
  users belong to no team, so anything team-scoped rejects them. Attach them to
  the team pivot with a role and set `current_team_id`. If `tests/Pest.php` has an
  `addTeamMember()` helper, use it; otherwise follow the pattern in
  `tests/Feature/Documents/DocumentIntegrationTest.php`.

## Records

None in-repo. The PR body is the record.

## Commit style

- Conventional Commits, via the **`git-commit`** skill.
- **Trailer, required:** `Co-Authored-By: Claude Opus 5 (1M context) <noreply@anthropic.com>`
  — unlike some sibling projects, this repo **does** carry the trailer.
- Explain *why*, not just what. Good messages here name the wrong assumption that
  was fixed and any behaviour change that is not a no-op.
- Only commit already-staged files.
- PR body ends with the
  `🤖 Generated with [Claude Code](https://claude.com/claude-code)` footer —
  this repo **does** want it.

## After the PR

Watch CI to a verdict. Use a Monitor with an until-loop rather than polling.

## What breaks in this codebase

- **Team/project authorization.** Does the rule delegate to
  `Project::isVisibleTo` / `WorkOrder::isVisibleTo`, or does it *duplicate* the
  logic inline? Duplicated copies silently miss new access sources. Check child
  records (work orders, tasks, deliverables, documents, folders, lists) and both
  tiers from `ChecksTeamAccess` (`canWrite` excludes viewers; `canAdminister` is
  owner+admin).
- **The `team_user` pivot excludes the owner.** `User::createTeam()` deliberately
  skips it, so `Rule::exists('team_user', …)` rejects the team owner. Membership
  must go through `$team->allUsers()` or `belongsToTeam()`.
- **API/MCP vs web parity.** The REST API and MCP tools must never be more
  permissive than the app they front. Every new visibility rule needs applying at
  both, **including parent lookups in Store requests.**
- **Inertia shared props.** A null prop consumed unguarded in the layout chain
  white-screens *every* page. Check `HandleInertiaRequests`, and remember
  middleware ordering matters: Inertia computes shared props **before** calling
  `$next()`.
- **Inertia response types.** An Inertia XHR that redirects to a non-Inertia route
  (a Folio/Blade page) renders inside an error modal. Use `Inertia::location()`.
- **Silent failures** — unguarded `$model->relation->prop`, soft-deleted parents
  returning `null` and dropping a guard, TOCTOU around unique constraints (catch
  `UniqueConstraintViolationException`).
- **Conventions** — Form Requests over inline validation, explicit return types,
  `config()` not `env()` outside config, eager loading / N+1, Eloquent over
  `DB::`, **Wayfinder helpers over hardcoded URLs** in frontend code.

Note: `/code-review` is user-triggered and billed — you cannot launch it; suggest
it if the change warrants that depth.
