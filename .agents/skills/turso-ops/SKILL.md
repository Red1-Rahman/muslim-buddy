---
name: turso-ops
description: "Use for any work involving the Muslim Buddy production database on Turso (libSQL): inspecting live data, creating branches, rehearsing migrations before deploy, schema changes, the multi-binding canary test for the PHP driver bug, token handling, free-tier quota questions, and Turso MCP tools. The production database holds live user progress and must never be modified or reseeded casually."
license: MIT
metadata:
  author: muslim-buddy (adapted from the Turso skill)
---

# Turso operations for Muslim Buddy

Production database: Turso Cloud, **libSQL engine**, free tier, name `muslim-buddy`, region `aws-ap-northeast-1`. It has live users. Treat every write as irreversible unless proven otherwise.

Related rules: `.agents/rules/turso-driver-safety.md`, `.agents/rules/database-schema.md`, `.agents/rules/deployment-render.md`.

## Ecosystem facts (so you do not recommend the wrong thing)

- **Turso Cloud**: hosted platform (orgs, groups, databases). **libSQL**: the SQLite fork and the default engine for cloud databases. **Turso** (engine): the newer SQLite-compatible rewrite, local/embedded and an engine option on the cloud.
- This project is **PHP**. It connects with the PHP `libsql` extension (Dockerfile: turso-php-extension v1.6.2) and the Laravel package `tursodatabase/turso-driver-laravel` 1.0.14. There are no first-party serverless drivers for PHP in the ecosystem notes, so do **not** suggest moving the production database to the Turso engine, `@tursodatabase/*` packages or `pyturso`: they do not apply to this stack.
- Local development uses plain SQLite. Do not point local dev at the production database.
- A schema or driver change here is a Laravel migration plus the driver patch, not an ORM swap.

## Safety ladder (use the least powerful tool that works)

1. **Read-only first**: `read_database` (MCP) or `turso db shell muslim-buddy "SELECT ..."` for inspection. Limit rows. Never select password hashes, tokens, emails or coordinates unless the task requires it; never paste them into chat or PRs.
2. **Branch for anything experimental**: `create_branch` (MCP) or `turso db create <branch-name> --from-db muslim-buddy` (confirm flags with `turso db create --help`). A branch is a copy, so it contains real user data: treat it as sensitive and **delete it when done**. Name it `harness-YYYYMMDD-purpose`.
3. **Writes**: `write_database`, `delete_from_database`, `evolve_schema`, `delete_database` and `set_database_config` on `muslim-buddy` itself need explicit, specific human approval in the current conversation ("yes, run this exact statement on production"). Default answer: no, do it on a branch.
4. Never run `DROP`, `DELETE` without `WHERE`, `UPDATE` without `WHERE`, `TRUNCATE`-style wipes, `migrate:fresh`, `migrate:rollback`, `db:wipe`, or seeders against production.

If a tool returns forbidden or not authorized, do not retry: the token scope is intentional. Ask the human to mint a token with the access they want via the Turso dashboard.

## MCP tools (when the Turso MCP server is connected)

Management: `list_databases`, `get_database`, `set_database_config`, `create_database`, `create_branch`, `list_branches`, `delete_database`, `database_analytics`.
Data: `read_database`, `write_database` (INSERT, UPDATE), `delete_from_database`, `evolve_schema` (DDL).
Refer to databases by **name**. `database_analytics` lists top queries over a time range: use it to find expensive queries that burn the free-tier read quota.

If MCP is not connected, use the `turso` CLI (`turso db list`, `turso db show muslim-buddy`, `turso db shell`, `turso db tokens create ...`).

## Procedure A: rehearse a migration before merging

Because `docker/entrypoint.sh` runs `php artisan migrate --force` on every deploy, a merged migration hits production within minutes.

1. Make the migration additive (see `laravel-best-practices` Migrations). Review for SQLite table-rebuild operations (drop, rename, change).
2. Create a branch of production: `harness-<date>-<migration>`.
3. Create a token for the branch only. Run migrations against the branch using the production-equivalent image so the driver patches apply:
   ```bash
   docker build -t muslim-buddy:local .
   # Record these counts on the production-derived branch before any migration:
   docker run --rm \
     -e APP_ENV=production -e APP_KEY=base64:TEMP_TEST_KEY= \
     -e DB_CONNECTION=libsql -e TURSO_DB_URL=libsql://<BRANCH-HOST> -e TURSO_DB_TOKEN=<BRANCH-TOKEN> \
     --entrypoint php muslim-buddy:local artisan tinker --execute='
   use Illuminate\Support\Facades\DB;
   foreach (["users", "prayer_logs", "user_verse_progress", "user_hadith_progress", "daily_goals"] as $table) {
       echo $table, ": ", DB::table($table)->count(), PHP_EOL;
   }
   '
   docker run --rm \
     -e APP_ENV=production -e APP_KEY=base64:TEMP_TEST_KEY= \
     -e DB_CONNECTION=libsql -e TURSO_DB_URL=libsql://<BRANCH-HOST> -e TURSO_DB_TOKEN=<BRANCH-TOKEN> \
     --entrypoint php muslim-buddy:local artisan migrate --force --pretend   # inspect SQL first
   docker run --rm \
     -e APP_ENV=production -e APP_KEY=base64:TEMP_TEST_KEY= \
     -e DB_CONNECTION=libsql -e TURSO_DB_URL=libsql://<BRANCH-HOST> -e TURSO_DB_TOKEN=<BRANCH-TOKEN> \
     --entrypoint php muslim-buddy:local artisan migrate --force
   ```
   Note `--entrypoint php` bypasses the entrypoint script, which is what you want (the script would also seed and cache). Use a throwaway `APP_KEY` (`php artisan key:generate --show`).
4. Verify: `SELECT sql FROM sqlite_master WHERE name = '<table>'`, record the same five user-table counts again and compare them to the pre-migration counts (`users`, `prayer_logs`, `user_verse_progress`, `user_hadith_progress`, `daily_goals`), and run the canary below.
5. Run the app against the branch for a smoke test if the change touches queries.
6. Delete the branch and revoke its token.
7. In the PR, state: branch used, migration output, row counts before and after.

Never put the branch token or URL in the repo or PR.

## Procedure B: the multi-binding canary

Goal: prove, per environment, whether the driver loses bindings. Read-only, safe on a branch (and safe on production, because it only reads).

```bash
docker run --rm \
  -e DB_CONNECTION=libsql -e TURSO_DB_URL=libsql://<HOST> -e TURSO_DB_TOKEN=<TOKEN> -e APP_KEY=base64:TEMP= \
  --entrypoint php muslim-buddy:local artisan tinker --execute='
use Illuminate\Support\Facades\DB;
echo "one binding  (expect 15): ", DB::select("select count(*) c from surahs where surah_number >= ?", [100])[0]->c, PHP_EOL;
echo "two bindings (expect 3) : ", DB::select("select count(*) c from surahs where surah_number >= ? and surah_number <= ?", [100, 102])[0]->c, PHP_EOL;
echo "eloquent two (expect 3) : ", App\Models\Surah::where("surah_number", ">=", 100)->where("surah_number", "<=", 102)->count(), PHP_EOL;
'
```

Interpretation:
- All three correct: the patches fix reads on this driver version. Record it in the PR; the rule can be relaxed **only by the maintainer**, in writing, in `turso-driver-safety.md`.
- "two" returns 114 or 15: bindings are still being dropped. The rule stands. Add the result to the PR.
- Command errors: report verbatim, do not guess.

Also test writes on a **branch** if you add a new write path: `firstOrCreate` on a throwaway row, read it back.

## Procedure C: inspecting live data safely

```sql
-- sizes and health
SELECT name FROM sqlite_master WHERE type='table' ORDER BY name;
SELECT COUNT(*) FROM users;  SELECT COUNT(*) FROM prayer_logs;  SELECT COUNT(*) FROM user_verse_progress;
-- integrity of static content
SELECT COUNT(*) FROM surahs;   -- 114
SELECT COUNT(*) FROM verses;   -- 6236
-- activity
SELECT date(created_at) d, COUNT(*) FROM users GROUP BY d ORDER BY d DESC LIMIT 14;
```

Aggregate counts only. Do not export personal data to chat or files.

## Tokens and secrets

- Tokens live in Render env vars (`TURSO_DB_TOKEN`) and a local `.env`. Never commit them, never print them (including token length is unnecessary).
- Prefer expiring tokens and rotation (`turso db tokens create muslim-buddy --expiration 30d`, adjust). The older agent notes used `--expiration none`: avoid that for anything other than the app's own runtime token, and prefer a read-only token for debugging (check `turso db tokens create --help` for `--read-only`).
- If a token appears in a log, chat or commit: revoke and recreate, then update Render and redeploy (full redeploy, not restart).

## Free tier awareness

Turso's free plan has storage, monthly rows-read and rows-written limits. Exact numbers change: check the dashboard and pricing page before making claims. Practical consequences for code review: N+1 queries, `LIKE '%x%'` full scans, leaderboard queries without limits, and per-request session writes all consume quota. When production errors look like quota or rate limits, check the dashboard and `database_analytics` before debugging code.

## Backups and recovery

- Branches and point-in-time restore (`create_branch` with a timestamp) are the recovery tools. Confirm retention for the current plan in the Turso docs.
- Before any risky production change (human-approved), create a branch as a restore point and note its name in the PR.

## Do not

- Do not "just fix the data" in production with ad-hoc SQL from a chat session.
- Do not reseed Quran or hadith tables to "repair" them; fix the cause and migrate or patch precisely, with approval.
- Do not run `ProductionSeeder`, `VerseSeeder`, `HadithSeeder` against production.
- Do not copy production data to a laptop or public place.
