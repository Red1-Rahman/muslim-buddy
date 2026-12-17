# AGENTS.md

Instructions for AI coding agents working on Muslim Buddy. Humans: this is also the fastest orientation doc.

## What this is

Muslim Buddy is a Laravel app for tracking personal Islamic practice: prayer times and logging, Quran reading and memorization (spaced review), hadith study, a Zakat calculator, points, streaks and leaderboards. Prayer times are computed locally (Meeus astronomical algorithms). Production has **live users with real progress data**.

- Live: https://muslim-buddy.onrender.com
- Repo: github.com/Red1-Rahman/muslim-buddy
- Maintainer: Redwan Rahman

## Stack (verified from the repo, not assumed)

| Layer | Fact |
|---|---|
| Language / framework | PHP 8.2 (composer platform pinned to 8.2.30), Laravel 10.50 (`laravel/framework ^10.10`) |
| Frontend | Blade + Tailwind via **CDN script**, Alpine 3 via CDN, Font Awesome 6.4 via CDN. No `package.json`, no Vite, no build step |
| Auth | Hand-rolled closures in `routes/auth.php` (Breeze is installed but not used for routes), Google via Socialite, Quran.Foundation OAuth (PKCE) |
| Database (local) | SQLite file |
| Database (prod) | Turso (libSQL, free tier) through `tursodatabase/turso-driver-laravel` **1.0.14** and a PHP `libsql` extension (Dockerfile pins turso-php-extension v1.6.2) |
| Hosting | Render (Docker, free plan): nginx + php-fpm under supervisord, port 8080 |
| Tests / CI | None existed before this branch. Harness adds PHPUnit scaffold, `.github/workflows/ci.yml`, `.coderabbit.yaml`. Tests run on stock SQLite (see `rules/testing.md`) |

## Commands

```bash
# First time local setup
cp .env.example .env && php artisan key:generate
# In .env set DB_CONNECTION=sqlite (the harness .env.example already does)
composer install
touch database/database.sqlite && php artisan migrate
php artisan db:seed --class=SurahSeeder        # offline. VerseSeeder and SurahInfoSeeder call external APIs

# Run locally. ALWAYS use the script, never bare `php artisan serve`
./start.sh                                      # http://127.0.0.1:8080

# Verify
./vendor/bin/pint --test <changed php files>    # style (whole repo is NOT Pint clean yet, see below)
find app routes database config -name '*.php' -print0 | xargs -0 -n1 php -l | grep -v '^No syntax errors'
php artisan route:list                          # boot smoke test
php artisan test                                # in-memory SQLite, no libsql extension needed
php -l docker/patch-libsql.php                  # required before committing patch changes
```

## Non-negotiable rules

1. **Never touch the production database from an agent session.** No `migrate:fresh`, `migrate:rollback`, `db:wipe`, `db:seed` (except `ProductionSeeder` via the normal deploy), no destructive SQL. Use a Turso **branch** for anything experimental. See `turso-ops` skill.
2. **Turso driver drops bindings.** Only the first bound parameter of a query is safe. Follow `.agents/rules/turso-driver-safety.md` for every query you write or edit.
3. **Migrations run automatically on every deploy** (`docker/entrypoint.sh` runs `migrate --force`). A merged migration is a production schema change. Additive only, nullable or defaulted columns, no drops, no renames, no data rewrites without explicit human approval.
4. **Never invent or "correct" Islamic content.** Quran text, translations, hadith text, isnad, grades, collection attribution and surah metadata come only from the data files or approved sources. See `.agents/rules/islamic-content-integrity.md`.
5. **Never log, echo or commit secrets** (Turso token, APP_KEY, Google and Quran.Foundation secrets, OAuth tokens).
6. **Do not leak internals to users**: no exception messages, file paths, line numbers or traces in HTTP responses.
7. **Do not "fix" unrelated things in a feature PR.** The Known Debt list below is a backlog, not scope.
8. **Protected paths need explicit human sign-off** (flag them in the PR): `docker/**`, `Dockerfile`, `render.yaml`, `database/migrations/**`, `database/seeders/**`, `resources/views/quran/*.json`, `resources/views/hadiths/**`, `app/Services/Prayer/**`, `app/Services/Astronomy/**`, `.github/workflows/**`.

## Where things live

```
app/Http/Controllers/        Prayer, Quran, Hadith, Zakat, Leaderboard, Profile, Auth/*
app/Models/                  User, PrayerLog, Verse, Surah, UserVerseProgress, DailyGoal, Hadith*, UserHadithProgress
app/Services/Prayer|Astronomy/   Prayer time engine (ported Meeus algorithms)
app/Services/QuranFoundation*    OAuth, profile sync, recitation audio
app/Providers/ConditionalLibSQLServiceProvider.php   registers libsql driver only if ext + env present
config/database.php          sqlite / libsql / mysql / pgsql connections
database/migrations|seeders/ schema and content seeders (Quran from API, hadith from CSV)
docker/                      entrypoint.sh, nginx.conf, supervisord.conf, patch-libsql.php (vendor patch)
resources/views/             Blade views. NOTE: quran/*.json and hadiths/**/*.csv data also live here
routes/web.php, auth.php     all routes (auth routes are closures)
```

## Rules and skills index

Always-on rules, read the ones relevant to your change before editing (`.agents/rules/`):

| Rule | Read when |
|---|---|
| `turso-driver-safety.md` | writing ANY Eloquent or query-builder code |
| `database-schema.md` | touching models, queries, migrations |
| `security.md` | controllers, routes, auth, error handling, logging |
| `laravel-conventions.md` | writing PHP |
| `islamic-content-integrity.md` | anything displaying or storing Quran, hadith, prayer, Zakat data |
| `frontend-blade.md` | editing Blade, CSS, JS |
| `deployment-render.md` | Docker, entrypoint, render.yaml, env vars |
| `testing.md` | adding or changing behavior |
| `git-workflow.md` | branching, commits, PRs |

Task skills (`.agents/skills/<name>/SKILL.md`), load when the task matches:

| Skill | Use for |
|---|---|
| `laravel-best-practices` | reviewing or writing Laravel code, N+1, validation, caching |
| `laravel-testing` | adding PHPUnit tests, factories, fakes |
| `turso-ops` | any live database work, branches, schema changes, bindings canary |
| `render-debug` | failed deploys, crashes, logs, metrics |
| `render-docker` | Dockerfile, image size, build errors |
| `quran-hadith-data` | seeding or validating Quran and hadith data |
| `prayer-times-engine` | prayer calculation, methods, madhab, accuracy |
| `quran-foundation-api` | OAuth login, profile sync, recitation audio |
| `ui-ux-refactor` | the planned UI overhaul, design tokens, accessibility |
| `shadcn` | only after the UI stack decision selects React + shadcn/ui |
| `playwright-e2e` | browser tests, visual baselines, a11y checks |

## Definition of done

A change is done when all are true:

- [ ] Scoped to the request; no drive-by refactors
- [ ] Queries obey `turso-driver-safety.md` (state this explicitly in the PR)
- [ ] `php -l` clean on changed files; Pint clean on changed files
- [ ] `php artisan route:list` boots
- [ ] Behavior covered by a test, or the PR says why not
- [ ] No secrets, no debug output, no new `dd()` / `dump()` / `var_dump()`
- [ ] Migration (if any) is additive and was rehearsed on a Turso branch
- [ ] UI changes: screenshots at mobile and desktop, Arabic text unchanged, keyboard and contrast checked
- [ ] PR description lists protected paths touched and any production risk

## Known debt (verified on 2026-12-16, do not fix opportunistically)

Security and correctness:
- `app/Exceptions/Handler.php` returns `file`, `line` and `trace` for JSON, `api/*` and `debug/*` requests regardless of `APP_DEBUG`.
- `GET /health` returns exception message, file, line and trace on failure and is public.
- `PrayerController::index` aborts with exception message and file:line; Google callback shows `Server Error: ... file:line` to the user.
- `GET /prayers/test` (developer accuracy page) is reachable by every logged-in user.
- No throttling on login, register, forgot-password.
- `GET /leaderboard/user/{userId}` renders `leaderboard.user-stats`, which does not exist in `resources/views/leaderboard/`. Route will 500. It also lets any user read any user's stats.
- `docker/entrypoint.sh` prints `TURSO_DB_URL` and token length to logs, and writes secrets into `/var/www/.env` with `sed`.
- `.env.example` had an unquoted `QF_USER_SCOPES` (breaks `artisan` on a fresh clone) and defaulted `DB_CONNECTION=mysql`. The `.env.example` shipped with this harness fixes both.
- The Turso package is auto-discovered and replaces the DB connection factory for every connection, so even local SQLite needs the `libsql` PHP extension unless the provider is excluded. Tests sidestep this with a rebind; local dev still needs the extension.

Data and queries:
- Several queries bind 2+ parameters (for example Quran and hadith `LIKE` search, `where('surah_number')` + `where('verse_number')`). Their behavior on Turso is unverified. Run the bindings canary in `turso-ops`.
- `QuranController::index` loads `verses` for all 114 surahs and runs one progress query per surah (N+1 on a metered free-tier database).
- Raw-SQL inlining is used as the workaround for the driver bug. It is only safe for server-generated or validated values (see the rule).
- `prayer_date` uses the app timezone (`APP_TIMEZONE`, default `Asia/Dhaka`), not the user's `timezone` column. Users in other zones can get the wrong "today".
- `PrayerLog::isOnTime()` is a stub that returns true; `on_time` is whatever the client posts.
- `CalculationParameters::$highLatitudeRule` is declared; confirm `PrayerTimes` actually applies it before trusting high-latitude output.

Repo hygiene:
- Whole codebase fails Pint (89 files). Run `./vendor/bin/pint` once as its own style-only commit before enforcing on diffs.
- `composer.phar` (3 MB) and `composer.lock` are tracked although `.gitignore` lists them. Keep the lock; consider removing the phar.
- No `.dockerignore`: `COPY . .` sends `.git`, `reference books/` PDFs and `composer.phar` into the build context.
- Laravel 10 is past security support. Plan an upgrade path (11, 12) separately from feature work.
- Quran translation source is not tracked on stored verse rows. `VerseSeeder` defaults to Quran Foundation resource 85 (M.A.S. Abdel Haleem); the hardcoded Al-Fatiha seed has no recorded translator. Do not attribute the latter without verification.
- Two near-identical `add_islamic_preferences_to_users_table` migrations exist; the 2025_12_01 one is an empty no-op. Do not delete either (migration history exists in production).

## Communication style for agents

- Prefer small, reviewable diffs. Explain *why* in the PR, not only what.
- If a rule here conflicts with the request, stop and ask. Do not silently pick one.
- When unsure about Islamic content, prayer calculation or Zakat rulings, say so and defer to the maintainer or a qualified source. Do not guess.
- Documentation style: no em dashes. Use commas, colons, parentheses or separate sentences.
