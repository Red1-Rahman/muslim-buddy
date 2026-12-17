---
name: render-docker
description: "Work on the Muslim Buddy Dockerfile, container startup, image size and build problems on Render: the single-stage php-fpm + nginx + supervisord image, the libsql PHP extension download, the Turso driver patches, .dockerignore, BuildKit caching, secrets handling, render.yaml Docker fields and local container verification. Use when editing Dockerfile, docker/*, render.yaml or diagnosing Docker build failures."
license: MIT
compatibility: Render web service with runtime docker
metadata:
  author: Render (adapted for muslim-buddy)
  version: "1.0.0-mb"
  category: deployment
---

# Render Docker deployments (Muslim Buddy)

All files here are **protected paths**: `Dockerfile`, `docker/**`, `render.yaml`. Changes need human sign-off. Read `.agents/rules/deployment-render.md` first.

## Current image (verified)

- Base `php:8.2-fpm` (Debian, glibc). Single stage. Installs curl, libpng, libxml2, zip, git, libsqlite3, nginx, supervisor.
- PHP extensions: pdo, pdo_mysql, pdo_sqlite, pcntl, bcmath, gd, xml.
- `libsql` PHP extension downloaded from the `turso-client-php` GitHub release `turso-php-extension-v1.6.2` (php-8.2, NTS, x86_64, **gnu** libc). Needs glibc: do not switch to Alpine.
- `composer:latest` copied in (unpinned). `composer install --no-dev --optimize-autoloader`.
- Driver patches after install: a `sed` that comments one line in `LibSQLDatabase.php` (so the `libsql://` URL is not blanked), then `php docker/patch-libsql.php` (three patches to `LibSQLConnection` and `LibSQLPDOStatement`).
- Nginx config and supervisor config copied in. `EXPOSE 8080`. `ENTRYPOINT ["/entrypoint.sh"]` which ends with `exec supervisord`.
- Render builds `linux/amd64` with BuildKit and caches layers.

## Blueprint fields (render.yaml)

| Field | Role |
|---|---|
| `runtime: docker` (current key; the repo still has legacy `env: docker`) | build from Dockerfile |
| `dockerfilePath` | default `./Dockerfile` |
| `dockerContext` | build context, default repo root |
| `dockerCommand` | overrides CMD (unused here, entrypoint is `ENTRYPOINT`) |
| `healthCheckPath` | not set today. See deployment rule about a cheap `/up` route |
| `autoDeploy`, `branch` | not set; confirm in the Render dashboard which branch deploys |

Secret values use `sync: false` in the Blueprint so they are set in the dashboard. Keep that for every credential.

## Improvements worth proposing (each needs approval, one at a time)

1. **Add `.dockerignore`.** There is none; `COPY . .` sends everything. Proposed:
   ```
   .git
   .github
   .agents
   .env
   .env.*
   !.env.example
   node_modules
   e2e
   vendor
   storage/logs/*
   storage/framework/cache/*
   storage/framework/sessions/*
   storage/framework/views/*
   database/*.sqlite
   "reference books"
   composer.phar
   *.md
   !README.md
   .DS_Store
   ```
   Careful: do **not** exclude `resources/views/quran`, `resources/views/hadiths` or `database/seeders` (seeders read them), nor `docker/`. Too aggressive ignore rules cause "file not found" in `COPY`. Verify with a build.
2. **Pin Composer**: `COPY --from=composer:2.8 ...` (pick the version you tested) for reproducible builds.
3. **Fail the build loudly if patches did not apply.** In the Dockerfile after patching, grep for the three markers and `exit 1` if absent (CI already checks this on a fresh vendor).
4. **Multi-stage**: builder with composer and dev tools, runtime stage with only runtime packages. Saves size and removes git/composer from the final image. Keep glibc.
5. **Drop root-owned writes**: ensure `storage` and `bootstrap/cache` are `www-data` writable (already done) and consider `USER` for php-fpm workers (nginx and supervisord start as root by design here).
6. **Entrypoint hardening**: remove the env echo block, create `.env` if missing, avoid writing secrets to disk with `sed` (let `config()` read real env vars), and quote values. Large change: needs a rehearsal build and a Render deploy to staging-equivalent. There is no staging; so test with `docker run` using a Turso **branch**.

The current Dockerfile does not create `.env`, while `docker/entrypoint.sh` edits it with `sed`. Ensure the image creates `.env` from `.env.example` before the entrypoint runs; do not assume a developer's ignored local `.env` is in the build context.

## Secrets in builds

- Never use `ARG` for secrets: build args end up in layer metadata.
- Runtime secrets come from Render env vars. Build-time secrets (private composer repos) would use `RUN --mount=type=secret`.
- Do not bake `.env` into the image. Keep it out of the context with `.dockerignore`.

## Build performance and caching

- Order: copy `composer.json` and `composer.lock` first, `composer install --no-scripts`, then copy the application, then run scripts. Today `COPY . .` precedes `composer install`, so any file change invalidates the vendor layer. Reordering is a meaningful speedup. Note `post-autoload-dump` runs `artisan package:discover`, so you may need `composer dump-autoload` after the copy.
- Use immutable references where possible (pinned extension URL already; pin the composer image).

## Local verification

```bash
docker build -t muslim-buddy:local .
docker run --rm --entrypoint php muslim-buddy:local -m | grep -i libsql
docker run --rm --entrypoint sh muslim-buddy:local -c \
  "grep -c 'protected function run(' vendor/tursodatabase/turso-driver-laravel/src/Database/LibSQLConnection.php"
docker run --rm --entrypoint php muslim-buddy:local -l docker/patch-libsql.php
```

Running the container *with* the entrypoint and production Turso variables will run migrations on the live database. Never do that. For an end-to-end boot test use a Turso **branch** (`turso-ops` Procedure A) and a throwaway `APP_KEY`.

## Signals and shutdown

`exec supervisord` makes supervisord PID 1, which forwards SIGTERM to its programs. Keep `exec` on the last line of any entrypoint edit. Render sends SIGTERM, waits (default 30s), then SIGKILL.

## Port

nginx listens on 8080 and the Dockerfile exposes 8080. Render routes to the detected open port. If you ever switch to relying on `PORT`, update `docker/nginx.conf` and test.

## Debugging build failures

1. Read the build log from the top, find the first failing step.
2. `libsql` extension download fails: check the release asset name for the PHP minor version and platform; compare with the URL in the Dockerfile.
3. "pattern not found" from the patch script: the driver source changed. Run the script on a fresh `vendor` locally (CI does this).
4. `COPY` file not found: `.dockerignore` too aggressive or wrong `dockerContext`.
5. Out of memory in build: reduce parallelism, avoid heavy steps.
6. Works locally, fails on Render: check architecture (amd64) and case-sensitive paths.

<!-- shared:documentation-retrieval -->
## Current documentation retrieval

For Render platform details that may change (Blueprint keys, build limits, health checks), retrieve the current Markdown documentation directly (for example `https://render.com/docs/deploys.md` and `https://render.com/docs/health-checks.md`, plus the Docker and Blueprint reference pages linked from the Render docs index) and read it before editing. If unavailable, say so rather than guessing.
<!-- /shared:documentation-retrieval -->
