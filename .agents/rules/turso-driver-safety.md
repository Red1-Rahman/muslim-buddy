# Turso driver safety (always on)

Applies to every query you write or edit: Eloquent, query builder, `DB::select`, relationships, `withCount`, `whereHas`, scopes.

## Why this rule exists

Production runs `tursodatabase/turso-driver-laravel` **1.0.14** (pinned by `composer.lock`) with a PHP `libsql` extension. In this version positional bindings were observed to be dropped after the first one, so a query with two or more bound values can silently run with the wrong filter and return wrong rows or wrong counts, with no error.

`docker/patch-libsql.php` patches the vendor code at image build time (three patches, converting `?` to `:p0, :p1...`). The project owner's working rule is still: **trust only the first bound parameter**. Whether the patches fully fix multi-binding reads has not been proven by an automated test. Until the canary in the `turso-ops` skill passes against a Turso branch, keep following the rule.

Local development uses SQLite, which does not have this bug. **Code that works locally can be wrong in production.** Never treat a green local run as proof.

## The rules

1. One bound parameter at most per query, and it must be the **first** `where`. Everything else is inlined with `whereRaw` using double-quoted column names.
2. Never use `whereBetween`. Use `whereRaw('"col" BETWEEN \'a\' AND \'b\'')` with server-generated dates.
3. Never use `->where('flag', true|false)` on boolean-like integer columns. Use `whereRaw('"flag" = 1')` or `= 0`.
   Affected columns: `is_read`, `is_completed`, `is_memorized`, `is_understood`, `on_time`, `in_congregation`, `at_mosque`, `all_prayers_completed`, `is_verified`, and the user preference booleans.
4. `whereHas`, `withCount` and `has` closures are subqueries. Inline everything inside them, they have their own bindings.
5. `whereIn` generates one binding per value. Avoid it on Turso, or inline a list of validated integers: `whereRaw('"id" IN (' . implode(',', array_map('intval', $ids)) . ')')`.
6. `orderBy`, `limit`, `offset` are not bound in Laravel's SQLite grammar for ints and are fine. Do not pass user input to `orderBy` without an allowlist.
7. `create()`, `update()`, `firstOrCreate()`, `increment()` and `save()` bind many values. They are used widely in the app (for example `PrayerLog::firstOrCreate`, `User::create`) and have worked in production, but treat any NEW write path on a new table as untested: rehearse on a Turso branch and read the row back.

## Safe pattern

```php
// SAFE: one bound param (user_id, first), the rest inlined from server-generated values
PrayerLog::where('user_id', $userId)
    ->whereRaw('"prayer_date" = \'' . now()->toDateString() . '\'')
    ->whereRaw('"is_completed" = 1')
    ->count();

// UNSAFE on Turso: three bindings
PrayerLog::where('user_id', $userId)
    ->where('prayer_date', $date)
    ->where('is_completed', true)
    ->count();
```

## Inlining safely (this is a SQL injection surface)

`whereRaw` with string concatenation is only acceptable for values that are one of:

- **Server generated**: `now()->toDateString()`, `Carbon::...->toDateTimeString()`, integer literals.
- **Cast**: `(int) $value`, `(float) $value`.
- **Allowlisted**: matched with `in_array($value, self::ALLOWED, true)` before use.
- **Escaped strings** when user text is unavoidable (email lookup, search): double single quotes, reject NUL bytes, and prefer a length cap.

```php
// If app/Support/Sql.php does not exist yet, create it rather than copy-pasting escapes around.
final class Sql
{
    public static function str(string $value): string
    {
        if (str_contains($value, "\0")) {
            throw new \InvalidArgumentException('NUL byte in SQL literal');
        }
        return "'" . str_replace("'", "''", $value) . "'";
    }

    public static function int(mixed $value): int
    {
        return (int) $value;
    }
}

// usage
User::whereRaw('"email" = ' . Sql::str($email))->first();
```

Existing code in `routes/auth.php` and `QuranFoundationAuthController` already uses `str_replace("'", "''", ...)`. SQLite string literals have no backslash escapes, so doubling quotes is the correct escape, but centralize it.

Never inline raw request input (`$request->input(...)`) without one of the four treatments above. LIKE patterns also need `%` and `_` handling if you want literal matching.

## Review checklist for any diff that touches queries

- [ ] Count the bound values per query, including inside closures and relationships. More than one? Rewrite.
- [ ] No `whereBetween`, no boolean `where`.
- [ ] Every inlined value is server-generated, cast, allowlisted or escaped.
- [ ] Relationship helpers (`wherePivot`, `whereHas`, `withCount`) were checked individually. `User::readVerses()` uses `wherePivot('is_read', true)`, which is a boolean binding.
- [ ] Row counts are plausible (a canary read on a Turso branch for new aggregate queries).
- [ ] N+1 avoided: every row read counts against the Turso free-tier quota.

## Environment gotchas

- Shell exports of `DB_CONNECTION=mysql` break local runs. Use `./start.sh` (it unsets DB variables) and keep `.env` on `DB_CONNECTION=sqlite`.
- `ConditionalLibSQLServiceProvider` calls `env()` in `register()`. That works on Render because the values are real process env vars. Do not copy this pattern; see `laravel-conventions.md`.
- Do not upgrade `tursodatabase/turso-driver-laravel` casually. `docker/patch-libsql.php` does exact string replacement on vendor source. After any driver version change, run the patch script on a fresh vendor and require all three "Patched" lines (CI does this).
