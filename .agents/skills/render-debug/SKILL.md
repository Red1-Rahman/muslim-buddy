---
name: render-debug
description: "Debug failed or unhealthy Muslim Buddy deployments on Render: build failures, containers that exit at start (migration or Turso connection failures), health check timeouts, crashes, slow responses and log analysis. Use when a deploy fails, the site is down or slow, or the user mentions Render logs, metrics or errors. Adapted from the Render debug skill for a Docker + Laravel + Turso service."
license: MIT
compatibility: Requires Render MCP tools or the Render CLI
metadata:
  author: Render (adapted for muslim-buddy)
  version: "1.1.0-mb"
---

# Debug Render deployments (Muslim Buddy)

Service shape: one Docker web service `muslim-buddy` (free plan), nginx + php-fpm under supervisord, Laravel 10, Turso database (not Render Postgres). Read `.agents/rules/deployment-render.md` first for what the entrypoint does at boot.

## Safety

- Read before you change. Logs, deploy status and metrics are read-only. Env var updates, redeploys and restarts are production changes: ask first.
- **Every deploy and every env var change re-runs `migrate --force` against the production Turso database.** Never "try a redeploy" while a migration is the suspected cause.
- Never print secret values from `get_service` output or env var listings.
- Verify the workspace and service id before acting (`list_services`).

## Access

Prefer Render MCP tools (`list_services`, `get_service`, `list_logs`, `get_metrics`, `list_deploys`, `update_environment_variables`). Metrics need MCP. If MCP is not configured, the CLI can fetch logs and deploys:

```bash
render services -o json
render logs -r <service-id> --type deploy -o json --limit 200
render logs -r <service-id> --level error -o json --limit 100
render logs -r <service-id> --tail -o text
```

`query_render_postgres` and Postgres metrics do not apply: the database is Turso (see `turso-ops`).

## Workflow

1. **Identify**: `list_services` then `get_service`. Note status, last deploy, plan, region.
2. **Which phase failed?**
   - Build phase (Docker build): `list_logs(type: ["build"])`.
   - Start phase (entrypoint): runtime logs right after the build, look for the echo block `=== ENV DEBUG ===`, then artisan output.
   - Serving phase: error-level logs and HTTP status logs.
3. **Match the error** against the table below.
4. **Fix at the root, then one redeploy.** If the same class of error repeats, scan the config and code for all likely causes in that class before the next redeploy (each redeploy costs minutes and re-runs migrations).
5. **Verify**: deploy reaches `live`, `GET /health` returns 200 JSON, `GET /` renders, login page renders, runtime logs are quiet.

## Error catalogue for this service

| Symptom in logs | Likely cause | Check or fix |
|---|---|---|
| `Failed to parse dotenv file. Encountered unexpected whitespace` | A value with spaces in `.env` is unquoted (seen with `QF_USER_SCOPES`) | Quote the value in `.env.example` and in the entrypoint's `sed` writes |
| `sed: can't read /var/www/.env: No such file` | `.env` not present in image; entrypoint assumes it exists | Make the entrypoint create it (`[ -f .env ] \|\| cp .env.example .env`). Needs maintainer approval (protected path) |
| `Class "LibSQL" not found`, `Unsupported driver`, `Database connection [libsql] not configured` | libsql PHP extension failed to load or provider skipped (`ConditionalLibSQLServiceProvider` needs ext + `TURSO_DB_URL` + `DB_CONNECTION=libsql`) | Look for `libsql extension loaded successfully` in build logs; check env vars exist |
| Build error downloading libsql extension | GitHub release URL or PHP minor version changed | Dockerfile pins `turso-php-extension-v1.6.2` for php-8.2 nts x86_64 glibc. Do not move to Alpine (needs glibc) |
| Build log: `LibSQL... pattern not found` | Driver version changed, `docker/patch-libsql.php` no longer matches vendor source | Pin driver version, update patch, require three "Patched" lines |
| `SQLSTATE ... no such table` / `no such column` right after deploy | Migration did not run or failed halfway | Read the `migrate` output in runtime logs; check `migrations` table via `turso-ops` (read only) |
| `SQLSTATE[HY000]: General error: 1 duplicate column name` | Migration partially applied earlier | Do not rerun blindly. Inspect schema (read only). Needs a corrective additive migration with approval |
| `HTTP 401` / `unauthorized` from Turso | Token expired, revoked or wrong database | Mint a new token (see `turso-ops`), update Render env var, full redeploy |
| `HTTP 429`, `quota`, `rate limit`, `reads exceeded` | Turso free-tier quota | Dashboard, `database_analytics`, find N+1 and full scans |
| Wrong counts or filters only in production | Driver binding bug | `turso-driver-safety.md`, run the canary |
| `Health check timeout` | App not on expected port, supervisord crash, migration slow, cold start | nginx listens on 8080; confirm supervisord started both programs. Cold starts on free plan are slow |
| Container restarts in a loop | `set -e` entrypoint failing (migrate or seed) | First error line after `=== ENV DEBUG ===` |
| `Allowed memory size exhausted` or exit 137 | Free plan memory (512 MB) with nginx + php-fpm | Reduce php-fpm children, avoid loading whole tables |
| `419 Page Expired` after deploy | Sessions are file-based on ephemeral disk, session lost on redeploy | Expected. Users must log in again. Not a bug |
| `Too many redirects` / mixed content | Proxy headers / `APP_URL` / `SESSION_SECURE_COOKIE` mismatch | Check `APP_URL=https://muslim-buddy.onrender.com`, TrustProxies |
| Audio missing on surah page | Quran.Foundation token or content API failing (non-fatal) | `Quran.Foundation content ... failed` warnings: see `quran-foundation-api` |

## Useful log searches

```
list_logs(resource: ["<id>"], text: ["SQLSTATE", "libsql", "LibSQL"], limit: 100)
list_logs(resource: ["<id>"], text: ["migrat"], limit: 100)
list_logs(resource: ["<id>"], statusCode: ["500", "502", "503"], limit: 50)
```

Laravel logs to stderr (`LOG_CHANNEL=stderr`), so application exceptions appear in runtime logs.

## Metrics

```
get_metrics(resourceId: "<id>", metricTypes: ["cpu_usage", "memory_usage", "memory_limit"])
get_metrics(resourceId: "<id>", metricTypes: ["http_latency"], httpLatencyQuantile: 0.95)
```

Interpretation: slow first request after idle is the free-plan cold start. Persistent slowness: suspect Turso latency (region `aws-ap-northeast-1` versus the Render region) and N+1 queries.

## Deploy lifecycle notes

- A deploy is asynchronous. A successful trigger does not mean live. Wait for status `live`, then verify behavior.
- Rollback redeploys old code. It does not reverse migrations or data.
- Env var changes require a full redeploy to take effect (config cache).
- Only one deploy runs at a time per service.
- Do not enable Render preview environments for this service while it shares the production database (see rules).

## Report format

When you finish, state: which phase failed, the first error line, root cause, the fix applied (or proposed), how it was verified, and whether any production-risk action (redeploy, env var change) happened.

<!-- shared:documentation-retrieval -->
## Current documentation retrieval

For platform behavior that may have changed (health check thresholds, plan limits, Blueprint keys), retrieve the current Render documentation Markdown directly (for example `https://render.com/docs/deploys.md`, `https://render.com/docs/health-checks.md`) rather than relying on memory or search summaries. If it cannot be retrieved, say so and avoid guessing changeable platform details.
<!-- /shared:documentation-retrieval -->
