---
name: laravel-testing
description: "Use when adding or changing PHPUnit tests, model factories or test helpers for Muslim Buddy: feature tests for controllers, unit tests for prayer time and points logic, faking Quran.Foundation and Nisab HTTP calls, time travel across timezones, authorization tests, and marking Turso-only tests. The repo had no tests before the harness; this skill defines the patterns."
license: MIT
metadata:
  author: muslim-buddy
---

# Laravel testing (Muslim Buddy)

Read `.agents/rules/testing.md` first. Short version: SQLite in memory, never Turso, fake all HTTP, control time, cite published sources for prayer times.

## Important: tests run on stock SQLite, not the Turso driver

The Turso package is excluded from Laravel auto-discovery (`composer.json` `dont-discover`) and only registered by `ConditionalLibSQLServiceProvider` for the `libsql` connection. `tests/CreatesApplication.php` also forces sqlite `:memory:` and rebinds the DB factory to Laravel's default so tests need no `libsql` extension. Never undo either without reading `.agents/rules/testing.md`. Anything that depends on driver behavior (bindings, transactions on libSQL) is verified by the canary in `turso-ops`, not by PHPUnit.

## Scaffold shipped with the harness

- `phpunit.xml`: forces sqlite in-memory, fixed test `APP_KEY`, blank Turso and API vars, array cache/session, sync queue.
- `tests/TestCase.php`, `tests/CreatesApplication.php` (rebinds the DB factory, see above)
- `database/factories/UserFactory.php`
- `tests/Feature/SmokeTest.php`, `tests/Unit/PrayerTimesSmokeTest.php` (ordering sanity only, not accuracy)

Run: `php artisan test`. Single test: `php artisan test --filter=name`.

## Adding factories

Models use `HasFactory` but only `User` has a factory. Add factories as you need them, in `database/factories/`, namespace `Database\Factories`. Autoload mapping already exists in `composer.json`.

```php
// database/factories/PrayerLogFactory.php
public function definition(): array
{
    return [
        'user_id' => User::factory(),
        'prayer_date' => now()->toDateString(),
        'prayer_name' => fake()->randomElement(['fajr', 'dhuhr', 'asr', 'maghrib', 'isha']),
        'is_completed' => false,
        'on_time' => false,
        'in_congregation' => false,
        'at_mosque' => false,
        'points_earned' => 0,
    ];
}
```

Respect CHECK constraints (`prayer_name` allowlist, hadith `status` allowlist). SQLite enforces them if the migration created them.

## Feature test template

```php
class PrayerLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_complete_another_users_prayer(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $log = PrayerLog::factory()->for($owner)->create();

        $this->actingAs($other)
            ->post(route('prayers.complete', $log->id))
            ->assertForbidden();

        $this->assertFalse($log->fresh()->is_completed);
    }

    public function test_completing_prayer_awards_points_and_updates_user(): void
    {
        $user = User::factory()->create(['total_points' => 0]);
        $log = PrayerLog::factory()->for($user)->create();

        $this->actingAs($user)
            ->post(route('prayers.complete', $log->id), ['on_time' => 1, 'in_congregation' => 1])
            ->assertRedirect(route('prayers.index'));

        $this->assertSame(25, $log->fresh()->points_earned);   // 10 base + 5 on time + 10 congregation
        $this->assertSame(25, $user->fresh()->total_points);
    }
}
```

Points table (from `PrayerLog::calculatePoints`): base 10, on time +5, congregation +10, mosque +5.

## Time and timezone tests

```php
Carbon::setTestNow('2026-03-20 22:30:00', 'UTC');   // 04:30 next day in Dhaka (UTC+6)
```

Write tests that show which calendar date a log gets for users in `Asia/Dhaka`, `America/New_York`, `UTC`. This documents the known timezone debt without fixing it inside an unrelated PR.

## Prayer times (accuracy tests)

- Expected values come from a published timetable (government or mosque authority) for a named city, date and method. Put the source URL and retrieval date in a comment.
- Tolerance: allow 1 minute (rounding differences). Never copy the implementation's output into the assertion.
- Cover: Dhaka (Karachi method, Hanafi/Shafi asr), Mecca (UmmAlQura), London (MWL, summer, high latitude), plus an equator and a polar edge case to document behavior.

## Faking external HTTP

```php
// AppServiceProvider installs a global 503 fake in testing. Reset the factory first,
// otherwise its wildcard can intercept your stubs (see .agents/rules/testing.md rule 4).
Http::swap(new \Illuminate\Http\Client\Factory);
Http::preventStrayRequests();
Http::fake([
    'https://prelive-oauth2.quran.foundation/oauth2/token' => Http::response(['access_token' => 'x'], 200),
    'https://apis-prelive.quran.foundation/content/api/v4/chapter_recitations/*' => Http::response(['audio_file' => ['audio_url' => 'https://example.test/a.mp3']], 200),
    'https://nisab.tahababa.com/*' => Http::response([], 500),   // exercises the fallback path
]);
```

Set config in the test: `config(['services.quran_foundation.client_id' => 'id', 'services.quran_foundation.client_secret' => 'secret'])`. Clear the token cache between tests (`Cache::flush()`).

## Turso-specific behavior

SQLite cannot reproduce the binding bug. For behavior that matters on Turso:

1. Write the normal test (runs on SQLite).
2. Keep Turso connectivity out of PHPUnit. If the query binds more than one value or you changed query shape, run the separate manual **canary / branch rehearsal** in `turso-ops` and note the result in the PR.

## What good looks like

- Test names read like requirements.
- One behavior per test; arrange with factories; assert on DB state and response.
- Authorization and validation covered for every endpoint.
- No sleeps, no network, no real clock, no Turso.

## Gotchas

- `RefreshDatabase` runs all migrations on SQLite each run. A migration that uses SQLite-incompatible raw SQL will fail tests: fix the migration, do not skip.
- Auth routes are closures in `routes/auth.php`; test them through HTTP, not by calling controllers.
- `welcome` and auth views load Tailwind from a CDN; feature tests only check HTML, so this is fine.
- Views reference `route()` names. A missing view (like `leaderboard.user-stats`) shows up as a 500 in a feature test: that is a legitimate finding.
