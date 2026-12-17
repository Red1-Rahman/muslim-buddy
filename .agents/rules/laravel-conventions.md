# Laravel conventions for this repo

Consistency beats theory: follow what sibling files already do. The `laravel-best-practices` skill gives defaults for gaps.

## Versions

PHP 8.2, Laravel 10.x. Do not use Laravel 11/12 only features (`bootstrap/app.php` `withRouting`, `casts()` method on models, `/up` route, slimmed skeleton). Verify unfamiliar APIs against the Laravel 10.x docs.

## Structure

- Controllers in `app/Http/Controllers`, extend `Controller`. Keep them thin; new domain logic goes in `app/Services/<Area>` (existing: `Prayer`, `Astronomy`, `QuranFoundation*`).
- Dependency injection through constructors with `private readonly` (see `QuranController`).
- Models: `$fillable` explicit (no `$guarded = []`), `$casts` for booleans and dates, relationships typed with return types where practical.
- New routes: controller actions, not closures. Existing auth closures in `routes/auth.php` stay until deliberately refactored.
- Config access: `config('services.quran.recitation_id')`. **Never call `env()` outside `config/*.php`.** With `config:cache` (run on every container start) `env()` outside config returns null unless the value is a real process env var. `ConditionalLibSQLServiceProvider` is an existing exception; do not copy it.
- New third-party settings go in `config/services.php`.

## Style

- PSR-12 via Laravel Pint, default Laravel preset (no `pint.json` yet). Run Pint on the files you touch.
- Strict, descriptive names. Prayer names are lowercase strings: `fajr`, `dhuhr`, `asr`, `maghrib`, `isha` (DB CHECK enforces this).
- Dates: store `Y-m-d` / `Y-m-d H:i:s`. Use Carbon. Be explicit about timezone (see below).
- No debug leftovers: `dd`, `dump`, `var_dump`, `print_r`, `Log::debug` with sensitive data.
- Comments explain why, not what. Docs and comments: no em dashes.

## Time and timezone

`APP_TIMEZONE` defaults to `Asia/Dhaka` and `now()` uses it. `users.timezone` exists (default `UTC`, set from the profile) and prayer times are computed in it, but `prayer_date` keys use `now()->toDateString()` (app timezone). Mixing the two causes wrong-day logs for users outside the app timezone. When touching prayer logging, resolve "today" through the user's timezone: `now($user->timezone)->toDateString()`, and add a test with `Carbon::setTestNow`.

## Validation

- Existing controllers validate inline with `$request->validate([...])`. New code: Form Request classes in `app/Http/Requests`.
- Allowed values already in code (reuse, do not duplicate): `calculation_method` in MuslimWorldLeague, Egyptian, Karachi, UmmAlQura, Dubai, MoonsightingCommittee, NorthAmerica, Kuwait, Qatar, Singapore, Tehran, Turkey. `madhab` in Shafi, Hanafi. `quran_translation` in english, arabic, both. `arabic_text_size` in small, medium, large. `daily_verse_goal` 1 to 100. `reminder_minutes` 0 to 60.

## Performance

- The production database is a metered free tier. Every row read costs quota. Avoid N+1, avoid loading whole tables, select columns, paginate lists.
- `LIKE '%x%'` searches on text columns full-scan. Keep result limits and minimum query length (existing code enforces some).
- External calls (Quran.Foundation, `nisab.tahababa.com`) are cached or time-boxed already. Keep `Cache::remember` for tokens and fail soft.

## Testing hook

Every behavior change adds or updates a test (see `testing.md`). Bug fixes start with a failing regression test.
