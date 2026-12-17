# Lessons learned (verified)

Single source of truth for past errors, fixed bugs and gotchas. Rules and procedures live in `.agents/rules/` and `.agents/skills/`; this file only records what was learned the hard way and links to the canonical owner. Add an entry only after a finding is verified, and update the canonical rule/skill instead of duplicating the fix here. No em dashes.

## Testing and local environment

- **Global 503 HTTP fake hides later stubs.** `AppServiceProvider::boot()` installs `Http::fake(['*' => 503])` in `testing`. A later `Http::fake([...])` appends callbacks, so the earlier wildcard can still match and the request returns 503 (hit while writing `QuranTranslationAttributionTest`). Fix: `Http::swap(new Factory); Http::preventStrayRequests(); Http::fake([...]);`. Canonical: `.agents/rules/testing.md` rule 4.
- **`:memory:` and Windows paths in `config/database.php`.** The old path logic prefixed every value not starting with `/` using `base_path()`, turning `:memory:` into a file path and breaking CI tests, and mangling `C:\...` paths. Fixed in commit `76e9ed5`; tests also assert sqlite `:memory:`. Canonical: `.agents/rules/testing.md` bootstrap section.
- **Turso package used to hijack all DB connections.** Auto-discovery replaced Laravel's `db.factory` for every connection, including SQLite, requiring the `libsql` extension even for tests and returning no rows for in-memory/transaction reads. Fixed in commit `76e9ed5` with `dont-discover` plus `ConditionalLibSQLServiceProvider`; tests keep the factory rebind as defense in depth. Do not undo without a container rehearsal. Canonical: `.agents/rules/testing.md` bootstrap section.

## Quran seeding and display

- **Partial API seeds from intermittent DNS failures.** `api.quran.com` sometimes fails with `cURL error 6: Could not resolve host: api.quran.com`. A local seed left 889/6,236 translations and 64/114 surah descriptions. `VerseSeeder` now fetches translator metadata, skips complete chapters, retries failed chapters and resumes missing rows. `SurahInfoSeeder` still lacks retries; verify counts after seeding. Canonical: `.agents/skills/quran-hadith-data/SKILL.md`.
- **Full `VerseSeeder` rerun clears translations first.** Its verse pass uses `updateOrCreate` with `translation_english => null` before the translation pass; a failed translation pass leaves rows null until the next successful run. Check all 6,236 rows have `translation_english` and `translation_source_name`. Canonical: `.agents/skills/quran-hadith-data/SKILL.md`.
- **Translation attribution must come from the API, not memory.** `/resources/translations` reports resource 85 as M.A.S. Abdel Haleem (`en-haleem`); the API is the source of truth for stored `translation_source_id` and `translation_source_name`. Local hardcoded Al-Fatiha JSON has no recorded translator. Canonical: `.agents/rules/islamic-content-integrity.md`.
- **Quran Foundation attribution and auto-translation.** Content from the Quran Foundation must show "Quran data provided by Quran Foundation" in an accessible place (app footer), keep each translation credited to its translator, and disable automatic browser translation of Translations endpoint content (`translate="no"`). Canonical: `.agents/rules/islamic-content-integrity.md` and `.agents/skills/quran-hadith-data/SKILL.md`.

## Query safety

- **Multi-binding update in `VerseSeeder`.** The transliteration update used `whereRaw('surah_number = ? AND verse_number = ?', [...])`, which violates the Turso rule. Changed to one bound parameter plus an inlined integer. Canonical: `.agents/rules/turso-driver-safety.md`.
