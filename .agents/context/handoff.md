# Handoff

Short, current state for the next agent. Update this when pausing work; keep durable rules in `.agents/rules/` and `.agents/skills/` and lessons in `lessons.md` (no duplication).

## Branch and recent commits

- Branch: `harness-ready`, pushed to `origin`.
- `ade4bbb` feat(quran): complete translation sync and record translator attribution.
- `76e9ed5` fix: preserve `:memory:` sqlite path in tests and scope Turso discovery.
- This docs/context update is committed on top of `ade4bbb`.

## Completed and verified locally

- All 6,236 local verses have `translation_english` and attribution (`translation_source_id = 85`, `translation_source_name = M.A.S. Abdel Haleem`) from `api.quran.com`.
- `VerseSeeder` fetches translator metadata from `/resources/translations`, retries incomplete chapters (3 rounds), skips already-complete chapters and stores attribution columns added by `database/migrations/2026_12_17_000001_add_translation_attribution_to_verses_table.php` (additive, nullable).
- Quran views show "Translation by M.A.S. Abdel Haleem:" or "Translation (attribution not recorded):"; translated text has `translate="no"`; app and welcome footers show "Quran data provided by Quran Foundation".
- Tests: 11 passed (46 assertions), including `tests/Feature/QuranTranslationAttributionTest.php`; Pint clean on changed files; `php -l` clean.
- Local DB (SQLite): 114 surahs, 6,236 verses, 6,236 translated and attributed, 64/114 surah descriptions, 1 sample hadith. Local test account exists (not recorded here).

## Open items / next steps

1. Confirm CI on `ade4bbb` is green (PHP, content, Docker, e2e jobs).
2. Production risk to verify before deploy: commit `76e9ed5` moved Turso registration from auto-discovery to `ConditionalLibSQLServiceProvider` (which reads `env()` in `register()`). Run the container-level rehearsal described in `.agents/rules/testing.md` to confirm the production container still connects with `config:cache` plus php-fpm `clear_env` before merging/deploying.
3. Production data: the translation-attribution migration adds nullable columns automatically on deploy, but production verses are not backfilled. A production backfill needs a Turso branch rehearsal and explicit maintainer approval per `.agents/skills/turso-ops/SKILL.md`; never write to production from an agent session.
4. `SurahInfoSeeder` still lacks retry/resume logic; local descriptions are 64/114. Rerun locally or add retries in a separate scoped change.
5. Protected paths touched in `ade4bbb`: `database/migrations/`, `database/seeders/`. Needs maintainer sign-off before merge.

## Read first

- `AGENTS.md` (commands, protected paths, debt).
- `.agents/rules/islamic-content-integrity.md` (translation attribution, Quran Foundation credits, Arabic display).
- `.agents/rules/testing.md` (HTTP fake reset, SQLite test setup).
- `.agents/skills/quran-hadith-data/SKILL.md` (seeding behavior and pitfalls).
- `.agents/context/lessons.md` (verified mistakes and fixes).
