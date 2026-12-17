# Git and PR workflow

## Branches

- Default branch: `main`. This work happens on `harness-ready`. Feature work branches from `main` after the harness merges.
- Branch names: `feat/<topic>`, `fix/<topic>`, `ui/<page-or-area>`, `chore/<topic>`, `docs/<topic>`.
- Never force-push a shared branch. Never rewrite history that includes a migration.

## Commits

- Small, single purpose, imperative subject under 72 chars: `fix: scope prayer log lookup to current user`.
- Separate commits for: style-only changes (Pint), dependency changes, migrations, data files. Mixed commits make review and rollback hard.
- Do not commit: `.env*` (except `.env.example`), `database/*.sqlite`, `storage/`, `vendor/`, `node_modules/`, Playwright output (`e2e/test-results`, `e2e/playwright-report`), real tokens.
- `composer.lock` is tracked and must stay: the Docker build and the driver patch depend on exact versions.

## Pull requests

Title: same convention as commits. Body must include:

1. What and why (link the issue).
2. **Production risk**: migrations, driver or Docker changes, env var additions, data file changes (yes/no, details).
3. **Turso binding statement**: "No query binds more than one parameter" or list exceptions with justification.
4. New env vars: name, purpose, where to set (Render), safe default.
5. Test evidence: commands run and results. UI: screenshots (mobile 390px and desktop 1440px).
6. Protected paths touched (see `AGENTS.md` rule 8).
7. For Islamic content: source citation and validator output.

## Review

- CodeRabbit reviews automatically (`.coderabbit.yaml`). Treat its comments as input, not authority. Resolve or answer each one.
- Protected paths require maintainer approval before merge.
- Squash merge feature branches; keep migration commits intact in history by not rewriting them after merge.

## Releases

Deploys happen from `main` by Render. There is no staging environment. Therefore: rehearse migrations on a Turso branch, keep PRs small, merge during low-usage hours, watch Render logs for the first deploy minutes (`render-debug` skill).
