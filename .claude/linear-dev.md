# linear-dev profile — Workumi

- **Linear project:** "Workumi"
- **Team:** Cowork Timisoara
- **Issue key prefix:** `COW`
- **Sibling projects on the same team:** "CoworkTm HR Portal" — **filter by
  project, not just by team.**

## Branch naming

Prefer the issue's Linear-suggested `branchName`; otherwise
`<type>/<issue-key>-<short-slug>` — e.g. `feat/cow-12-work-order-budget-filter`.

`git fetch origin` and branch off an up-to-date `origin/main` — this repo moves
fast and parallel work lands directly on `main`.

## Plan the full stack

For anything touching the work graph (Project → WorkOrder → Task/Deliverable),
plan the **full stack** up front: Eloquent model + migration + factory, policy /
`isVisibleTo` visibility, Form Request, Inertia page, **and** the REST API and
MCP tool surfaces — the API and MCP tools must never be more permissive than the
web app. Missing one of those surfaces is the usual source of rework.

## Conventions to follow while implementing

Follow CLAUDE.md **and the Laravel Boost guidelines**.

- Every change gets tests: **Pest v4**, feature tests by default, using factories
  and their custom states.
- Form Requests over inline validation; explicit return types; `config()` not
  `env()` outside config files; Eloquent over `DB::`; eager load to avoid N+1.
- Frontend: React 19 + Inertia v2 pages under `resources/js/pages`, Radix UI
  primitives, Tailwind v4. Use **Wayfinder** route helpers (`@/actions`,
  `@/routes`) instead of hardcoded URLs, and run `php artisan wayfinder:generate`
  after adding or renaming routes.

## Project skills to activate

`pest-testing`, `inertia-react-development`, `wayfinder-development`,
`tailwindcss-development`, `fortify-development`, `folio-routing`
