---
name: laravel-best-practices
description: "Apply when writing, reviewing or refactoring Laravel 10 PHP code in Muslim Buddy: controllers, models, migrations, validation, services, Eloquent queries, caching, HTTP client calls, error handling and Blade data preparation. Triggers on N+1 and query performance, authorization and input safety, validation, config, route definitions and structure decisions. Adapted for this repo: Turso free-tier database, driver binding bug, Laravel 10 and PHP 8.2."
license: MIT
metadata:
  author: laravel (adapted for muslim-buddy)
---

# Laravel best practices (Muslim Buddy edition)

Defaults for gaps. The repo's own patterns win (see `.agents/rules/laravel-conventions.md`). Before applying anything here, read the **Turso rule**: `.agents/rules/turso-driver-safety.md`. It overrides generic Laravel advice whenever they conflict (for example `whereBetween`, `whereIn`, boolean `where`).

## Consistency first

1. Look at sibling files (other controllers, models, tests) and copy the established pattern.
2. Deviate only for a correctness or security defect, and say so in the PR.
3. Smallest coherent change. Do not introduce a second way to do the same job.

## How to apply

1. Identify each concern touched, map it to a section below, read that section.
2. Check version-sensitive APIs against Laravel 10.x docs (not 11 or 12).
3. Write the change, then run: `pint` on changed files, `php -l`, `php artisan route:list`, `php artisan test`.
4. Re-read the diff against the mapped sections.

## Database performance (metered free tier)

- Every row read is billed against the Turso quota. Treat N+1 as a cost bug, not just a speed bug.
- Eager load: `with('relation:id,col')`. Do not eager load relations you do not render. `QuranController::index` loads all verse ids for 114 surahs only to ignore them; replace with one grouped aggregate.
- Aggregate in SQL, not PHP: `selectRaw('surah_number, count(*) c')->groupBy('surah_number')` instead of looping with `count()`.
- Select needed columns, paginate lists, cap result sets (`limit`). Leaderboards already use `limit(100)`.
- Index only with a migration and a reason. Known missing: `user_verse_progress.next_review_at`. Adding an index is additive and safe; still rehearse on a branch.
- `LIKE '%term%'` cannot use an index. Require a minimum term length and a result cap. For real search, consider an FTS5 virtual table later (separate project).
- Never run queries in Blade or in loops inside Blade.

## Eloquent

- Explicit `$fillable`, `$casts` (booleans as `boolean`, dates as `date`/`datetime`).
- Relationship methods return typed relations. Use them via the query-builder form (`$user->prayerLogs()->...`) for counts to avoid loading collections.
- Pivot filters like `wherePivot('is_read', true)` are boolean bindings. See the Turso rule.
- Atomic counters: `increment()` is fine (single statement). For read-modify-write on `total_points` and streaks consider `DB::transaction` and keep it short.
- Idempotent writes use `firstOrCreate` / `updateOrCreate` keyed by the unique indexes (`prayer_logs`: user, date, name; `user_verse_progress`: user, verse; `daily_goals`: user, date).

## Security

- Scope every lookup by `Auth::id()` or check ownership. `LeaderboardController::userStats($userId)` is an example of what not to copy.
- Mass assignment: never `$request->all()` into `create`/`update`. Use `$request->validated()`.
- Output: `{{ }}` only. Redirects: only to named routes or `intended()`.
- No exception text, file, line or trace in responses. Log with context instead.
- Throttle anything expensive or auth related: `Route::middleware('throttle:10,1')`.
- Uploads: none exist today. If added: validate mimes and size, store outside `public/`, random names.

## Validation

- New endpoints: Form Request. Rules as arrays. Allowlist enums with `Rule::in`. Normalize after validation with `$request->validated()`.
- Booleans from forms: `$request->boolean('x')`.
- Return 422 JSON for AJAX (Laravel does this when `Accept: application/json`).

## Routing and controllers

- Controller actions, not closures, for new routes. Name every route. Group with `prefix` and `name`.
- Keep `/api/*` consistent: it currently lives in `routes/web.php` under the web middleware (session and CSRF) and Sanctum for `/api/user`. Do not mix stateless token API assumptions into it.
- Route model binding is safe and clean, but implicit binding issues a single-binding query on `id`: acceptable under the Turso rule. Still scope by owner.

## Migrations (production applies them on deploy)

- Additive only: new nullable or defaulted columns, new tables, new indexes.
- No `dropColumn`, `renameColumn`, `change()` or type changes without human approval: on SQLite these rebuild the table.
- `down()` must be reversible in theory but is never run in production.
- Never edit a migration that has shipped. Add a new one.
- Rehearse on a Turso branch (`turso-ops` skill). Large backfills run as a separate, throttled command, not inside `up()`.
- Foreign keys: `->constrained()->cascadeOnDelete()` for user-owned data.

## Caching

- Drivers are `file` in production on an ephemeral disk. Cache only what is cheap to rebuild (API tokens, nisab data).
- Always set a TTL. Key by environment and inputs: the Quran.Foundation token cache key includes the client id hash and environment, copy that style.
- Do not cache per-user data in `file` cache without an invalidation plan.

## HTTP client (outbound)

- `Http::timeout(n)->retry(times, ms)->...` always. Handle `!$response->successful()`.
- Optional integrations fail soft and log a warning without secrets (see `QuranFoundationContentService`).
- Fake in tests with `Http::fake`.

## Error handling

- Catch narrowly. `catch (\Throwable)` that swallows silently hides data bugs (`QuranController::show` audio fallback is the acceptable pattern: optional feature, non-fatal).
- Log with structured context: `Log::warning('msg', ['user_id' => $id])`. Never log tokens or location.
- User-facing messages are generic and actionable.

## Config and env

- `env()` only in `config/*.php`. Everything else uses `config()`.
- New setting: `config/services.php` (third party) or a new config file, plus `.env.example` entry with a safe default, plus Render env var note in the PR.

## Collections and bulk operations

- Prefer DB aggregates over collections for counts and sums.
- For large exports or maintenance, `chunkById`. Do not chunk with offsets on a changing table.

## Blade views

- Controllers prepare data. Views format it.
- Extract repeated markup to anonymous components in `resources/views/components` (this is how the UI refactor should proceed).
- No queries, no business logic, no `{!! !!}` without justification.

## Style and architecture

- Pint default preset, PSR-12. Thin controllers, services for domain logic (`app/Services/...`). No speculative abstractions: extract when it removes real duplication or enables a test.
- Do not add Laravel packages without maintainer approval (image size, free-tier memory, license).
- Dates and timezones: see `laravel-conventions.md` ("Time and timezone").

## Review checklist

- [ ] Turso binding rule satisfied (count bound params per query)
- [ ] Authorization and ownership
- [ ] N+1 and row-read cost
- [ ] Validation and generic errors
- [ ] No `env()` outside config, no debug output
- [ ] Migration additive and rehearsed
- [ ] Tests added or updated
