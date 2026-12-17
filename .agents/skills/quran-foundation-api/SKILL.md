---
name: quran-foundation-api
description: "Use when working on Quran.Foundation integration in Muslim Buddy: OAuth2 login with PKCE (QuranFoundationAuthController), token exchange (QuranFoundationOAuthService), profile sync (QuranFoundationUserService), chapter recitation audio (QuranFoundationContentService), prelive versus production environments, QF_* and QURAN_API_* configuration, and faking these calls in tests."
license: MIT
metadata:
  author: muslim-buddy
---

# Quran.Foundation integration

## Components (verified)

| File | Role |
|---|---|
| `app/Services/QuranFoundationOAuthService.php` | environment switch, base URLs, PKCE verifier, state, nonce, authorization URL, token exchange |
| `app/Http/Controllers/Auth/QuranFoundationAuthController.php` | `redirect`, `callback`, `sync`, `disconnect`; resolves or creates the local user; stores tokens and profile in the **session** |
| `app/Services/QuranFoundationUserService.php` | user profile fetch and sync using OAuth tokens |
| `app/Services/QuranFoundationContentService.php` | client-credentials token (cached 50 minutes) and `chapter_recitations/{reciter}/{chapter}` audio URL |
| `config/services.php` | `quran` (recitation id, public API base) and `quran_foundation` (environment, client id and secret, redirect URI, scopes) |
| `QuranController::show` | tries the authenticated content API, falls back to public `api.quran.com`, fails soft (no audio) |

Routes: `/auth/quran-foundation/redirect`, `/callback`, `POST /sync`, `POST /disconnect`.

## Environments

`QF_ENV` is `prelive` or `production` (anything else becomes `prelive`).

| | prelive | production |
|---|---|---|
| OAuth | `https://prelive-oauth2.quran.foundation` | `https://oauth2.quran.foundation` |
| API gateway | `https://apis-prelive.quran.foundation` | `https://apis.quran.foundation` |

Render sets `QF_ENV=production`, `QF_REDIRECT_URI=https://muslim-buddy.onrender.com/auth/quran-foundation/callback`, scopes `openid offline_access user`. Locally, `.env.example` uses prelive and `http://localhost:8080/...` redirect.

Env var names: `QF_CLIENT_ID` and `QF_CLIENT_SECRET` fall back to `QURAN_API_CLIENT_ID` and `QURAN_API_CLIENT_SECRET`. `QF_USER_SCOPES` contains spaces and **must be quoted** in `.env` files, otherwise Laravel fails to parse the file.

## Flow facts

- Authorization code flow with PKCE (S256). `state`, `nonce` and `code_verifier` are stored in session key `qf_oauth` and **pulled** (single use) in the callback. State mismatch aborts with a validation error.
- Tokens are stored in session `qf_tokens`, profile in `qf_profile`. Sessions are file-based and lost on deploy: users must reconnect after each deploy. Not a bug.
- Local user resolution: by `qf_user_id` (OIDC `sub`), else by email, then links `qf_user_id`, `qf_email`, `qf_profile_synced_at`. Email linking trusts the provider's email: treat unverified email claims carefully if this is touched.
- Existing queries use inline `whereRaw` with doubled quotes (Turso binding rule). Keep that.

## Rules

1. Never log tokens, ID tokens, client secrets or full token responses. Existing warnings log status codes only; keep it that way.
2. All outbound calls: `timeout`, small `retry`, handle non-2xx, return null on optional features (audio).
3. Do not add scopes without a reason; request the minimum. Document new scopes in the PR.
4. Do not store access or refresh tokens in the database without maintainer approval and encryption (`encrypted` cast). Today they live only in the session.
5. Content API rate limits and terms apply. Cache what is cacheable (audio URLs per chapter and reciter are stable: consider `Cache::remember` with a TTL).
6. Respect the data source: translations and recitations must keep attribution.
7. Changes to redirect URIs require updating the provider console and Render env vars together.

## Testing

```php
Http::preventStrayRequests();
Http::fake([
    'https://prelive-oauth2.quran.foundation/oauth2/token' => Http::response(['access_token' => 't', 'expires_in' => 3600], 200),
    'https://apis-prelive.quran.foundation/content/api/v4/chapter_recitations/7/1' =>
        Http::response(['audio_file' => ['audio_url' => 'https://example.test/1.mp3']], 200),
]);
config(['services.quran_foundation.environment' => 'prelive',
        'services.quran_foundation.client_id' => 'id',
        'services.quran_foundation.client_secret' => 'secret']);
Cache::flush();
```

Test: audio URL returned; token failure returns null; missing credentials return null without any HTTP call; callback with wrong state is rejected; callback links an existing user by email without duplicating.

## Debugging

| Symptom | Check |
|---|---|
| "OAuth client is not configured" | `QF_CLIENT_ID`, `QF_REDIRECT_URI` present in the Render env (and a full redeploy happened) |
| Redirect URI mismatch at the provider | exact URI, scheme and trailing slash must match the console |
| State mismatch | session lost between redirect and callback (domain or cookie settings, `SESSION_SECURE_COOKIE`, deploy in between) |
| No audio on the surah page | warnings `Quran.Foundation content ... failed` in logs; fallback to the public endpoint should still work |
| 401 from gateway | token scope or environment mix (prelive credentials against production URLs) |
