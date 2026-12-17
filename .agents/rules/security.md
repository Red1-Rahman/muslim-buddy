# Security and privacy rules (always on)

Muslim Buddy stores religious practice data (when and whether people pray, what they read) plus location coordinates and email addresses. Treat this as sensitive personal data.

## Rules for new and changed code

1. **Authorization on every resource id.** Scope by the authenticated user, never trust an id from the URL.
   ```php
   $log = PrayerLog::where('user_id', Auth::id())->findOrFail($id);   // preferred (404 for others)
   // existing code uses findOrFail + `if ($log->user_id !== Auth::id()) abort(403)`; both are acceptable
   ```
   Note `findOrFail($id)` followed by a check is fine; the binding rule from `turso-driver-safety.md` still applies (single bound id).
2. **Validate all input.** New endpoints use a Form Request. Allowlist enums with `Rule::in(...)`. Cast numeric inputs.
3. **Errors are generic to the user, detailed in logs.** Never return `$e->getMessage()`, `getFile()`, `getLine()`, `getTraceAsString()` in a response. Log them with `Log::error(..., ['context'])`.
4. **No secrets in logs or output.** Redact `Authorization` headers, tokens, `client_secret`, `APP_KEY`. Do not log full OAuth token responses.
5. **Blade escaping:** use `{{ }}`. `{!! !!}` requires a comment explaining why the value is trusted and sanitized.
6. **CSRF:** every state-changing route is POST/PUT/DELETE inside the `web` middleware group. AJAX sends the `csrf-token` meta value.
7. **Outbound HTTP:** always set `timeout()`, handle non-2xx, and fail soft for optional integrations (audio, nisab). Never send user identifiers to third parties unless required (Quran.Foundation sync is user-initiated).
8. **Rate limit** auth-adjacent and expensive endpoints with `throttle` middleware. Login, register, forgot-password, reset-password, search endpoints (`/hadith/search/ajax`, `/quran/search`) currently have none.
9. **Sessions and cookies:** production sets `SESSION_SECURE_COOKIE=true`. Regenerate the session on login (existing code does). Keep it that way.
10. **Personal data minimization.** Do not add new places that expose another user's name, points or prayer stats. The leaderboard already does; do not extend it (see Privacy).

## Privacy (product-level)

- The leaderboard exposes names, points, streaks and prayer counts of all users to all logged-in users. Showing worship publicly can be sensitive for users. Any change to it should move toward **opt-in visibility** (display name or anonymous, hidden by default), never toward more exposure.
- Location: `latitude` and `longitude` are stored per user. Do not log them, do not send them to third parties, do not show them to other users.
- Account deletion must remove all user rows (FKs cascade). If you add a table with `user_id`, add the FK with cascade.

## Known issues (backlog, do not fix inside unrelated PRs)

See "Known debt" in `AGENTS.md`. The short list: verbose exception rendering in `Handler`, verbose `/health`, `abort(500, "..file:line")`, entrypoint echoing, no throttling, dev route `/prayers/test` exposed, missing `leaderboard.user-stats` view with unscoped user lookup.

When you do fix these, the target behavior is:

- `Handler::render` returns details only when `config('app.debug')` is true.
- `/health` returns `{"status":"ok"}` or `{"status":"error"}` with HTTP 200 or 503 and no exception text. Keep it cheap. Consider a second `/up` route that does not touch the database for Render's health check, so a Turso blip does not restart the container.
- `/prayers/test` is removed or restricted to `APP_ENV=local`.

## Secrets inventory (names only)

`APP_KEY`, `TURSO_DB_URL`, `TURSO_DB_TOKEN`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `QURAN_API_CLIENT_ID`, `QURAN_API_CLIENT_SECRET`, `QURAN_API_AUTH_TOKEN`, `QF_CLIENT_ID`, `QF_CLIENT_SECRET`. They live in Render env vars and a local `.env`, never in git. The old agent file suggested minting a Turso token with `--expiration none`. Prefer expiring tokens and rotate on a schedule; use a read-only token for debugging sessions where the CLI supports it.

If a secret is ever pasted into a chat, PR, issue or log: treat it as leaked and rotate it.
