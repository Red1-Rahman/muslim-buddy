# Deployment rules (Render + Docker + Turso)

## How a deploy behaves (verified from the repo)

1. Render builds the `Dockerfile` (single stage, `php:8.2-fpm`): installs system packages and PHP extensions, downloads the `libsql` PHP extension (turso-php-extension v1.6.2, GNU libc build), `composer install --no-dev --optimize-autoloader`, applies the driver patches (a `sed` on `LibSQLDatabase.php` plus `docker/patch-libsql.php`), copies nginx and supervisor configs.
2. Container start runs `docker/entrypoint.sh`, in this order:
   1. prints some env values (including `TURSO_DB_URL`), writes `TURSO_DB_URL`, `TURSO_DB_TOKEN`, `DB_CONNECTION` and Quran API URLs into `/var/www/.env` with `sed`
   2. `php artisan config:clear`
   3. **`php artisan migrate --force`** against the **production Turso database**
   4. `php artisan db:seed --class=ProductionSeeder --force` (skips if surahs and verses already exist)
   5. `config:cache`, `route:cache`, `view:cache`
   6. `exec supervisord` (nginx on 8080 plus php-fpm)
   `set -e` is on: a failing migration means the container exits and the deploy fails.
3. `render.yaml` uses the legacy key `env: docker` (current Blueprint key is `runtime: docker`), `plan: free`, no `healthCheckPath`, no explicit branch or `autoDeploy`.

## Rules

1. **A merge to the deploy branch is a production schema migration.** See `turso-ops` for the rehearsal procedure. Never merge a migration that was not rehearsed on a Turso branch.
2. **Never enable Render preview environments or point a second Render service at the production `TURSO_DB_URL`.** Each boot would run `migrate --force` against production.
3. **Do not point the Render service at `harness-ready` or any feature branch** while it holds production env vars.
4. Env var changes require a **full redeploy**, not a restart, because config is cached at start (and `.env` is rewritten by the entrypoint). A Render env var update triggers a redeploy, which re-runs migrations.
5. `docker/patch-libsql.php` does exact string replacement on vendor code. Run `php -l docker/patch-libsql.php` before committing. After any change to `composer.lock` affecting `tursodatabase/*`, verify all three "Patched" messages (CI does).
6. Do not add `echo` of secrets to the entrypoint. Existing debug echoes should shrink over time, not grow.
7. Do not change `EXPOSE 8080`, nginx listen port, or `supervisord.conf` without testing the container (`docker build` and run). Render must see the port open.
8. Sessions and cache use the `file` driver on an ephemeral filesystem: every deploy or restart logs all users out. Treat that as expected until sessions move to a shared store. Do not "fix" it inside unrelated work; if you do, remember sessions in the database add a Turso write per request.
9. Free plan: the service spins down when idle and cold starts are slow. Keep startup work (migrations, cache builds) lean. Free Turso has monthly read/write quotas; check the dashboard before blaming code for sudden failures.
10. Production Quran data is fetched from the public API by `VerseSeeder` only when tables are empty. Never trigger a reseed on production.

## Verifying a change locally

```bash
docker build -t muslim-buddy:local .
docker run --rm --entrypoint php muslim-buddy:local -m | grep -i libsql          # extension loaded
docker run --rm --entrypoint sh muslim-buddy:local -c \
  "grep -c 'protected function run(' vendor/tursodatabase/turso-driver-laravel/src/Database/LibSQLConnection.php"  # expect 1
```

Do not `docker run` the image with production `TURSO_*` variables to "test": the entrypoint will migrate the live database.

## Rollback reality

A Render rollback redeploys old code but does **not** reverse migrations or data. Because migrations are additive-only by rule, the previous code should still work against the newer schema. A destructive migration breaks that guarantee, which is why they are forbidden without approval.

Use the `render-debug` and `render-docker` skills for diagnosis.
