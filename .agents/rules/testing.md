# Testing rules

## State of the repo

Before this branch there was no `tests/` directory, no `phpunit.xml`, and no model factories (models declare `HasFactory`, but `User::factory()` would fail). PHPUnit 10, Mockery and Collision are in `require-dev`. The harness adds a minimal scaffold: `phpunit.xml`, `tests/TestCase.php`, `tests/CreatesApplication.php`, `database/factories/UserFactory.php`, a smoke test.

## How the test bootstrap works (important)

`tursodatabase/turso-driver-laravel` is auto-discovered (`composer.json` has an empty `dont-discover`) and replaces Laravel's `db.factory` for **every** connection, including plain SQLite. Without the `libsql` PHP extension any query fails with `Class "LibSQL" not found`. With the extension, in-memory databases and transaction-wrapped tests did not behave like stock SQLite (reads returned no rows). `tests/CreatesApplication.php` therefore rebinds `db.factory` to Laravel's stock `ConnectionFactory`, so tests run on stock SQLite and need no extension (CI relies on this). Consequence: **tests cannot catch driver bugs**. Use the canary in `turso-ops`.

Do not change `composer.json` `dont-discover` to "fix" this. `ConditionalLibSQLServiceProvider` reads `env()` in `register()`, and with `config:cache` plus php-fpm `clear_env` that may return null in production, which could unregister the driver. Changing driver registration is a production-risk change that needs a container-level rehearsal.

## Rules

1. **Tests never touch Turso.** `phpunit.xml` forces `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` and blanks `TURSO_DB_URL` and `TURSO_DB_TOKEN` with `force="true"`. Do not override this in a test.
2. Use `RefreshDatabase` for feature tests. SQLite in memory is fast and matches local development.
3. SQLite cannot reproduce the Turso binding bug. Behavior that depends on multi-binding queries must additionally be proven by the manual canary in `turso-ops` against a Turso branch. Mark such tests `@group turso` and keep them out of the default run.
4. External services are always faked: `Http::fake()` for Quran.Foundation (token, content, userinfo), `api.quran.com`, `nisab.tahababa.com`. No test makes a real network call.
5. Time is controlled: `Carbon::setTestNow()`. Prayer logic tests must include a user whose timezone differs from `APP_TIMEZONE`.
6. Expected values for prayer times come from **published timetables** (cite the source in the test), never from running the implementation and pasting the output.
7. Every bug fix starts with a failing regression test. Every new endpoint gets: guest redirect test, happy path, validation failure, and an authorization test (another user's resource returns 403 or 404).
8. Islamic data tests assert invariants (114 surahs, ayah counts, six collections), not text content, unless a golden file is maintainer approved.
9. Keep tests deterministic and independent of Render, Turso, the clock and the network.

## Priorities (highest value first)

1. Auth and authorization: login, register, ownership checks on `PrayerController::complete/toggle`, `QuranController` progress endpoints, hadith progress.
2. Points and streak logic: `PrayerLog::markAsCompleted` (10 base, +5 on time, +10 congregation, +5 mosque), `User::updatePrayerStreak`.
3. Spaced review scheduling in `UserVerseProgress`.
4. `PrayerTimes` for reference cities (Dhaka, Mecca, London, Cairo, Istanbul, Gaza are already in the dev page) against published timetables.
5. Zakat calculator with faked nisab.
6. Quran.Foundation OAuth state and PKCE handling with faked HTTP.

## Commands

```bash
php artisan test                         # default suite
php artisan test --filter=PrayerLog      # focus
php artisan test --group=turso           # only with TURSO_TEST_* pointing at a BRANCH database
```

See the `laravel-testing` skill for patterns and `playwright-e2e` for browser tests.
