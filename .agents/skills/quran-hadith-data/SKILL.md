---
name: quran-hadith-data
description: "Use when seeding, importing, validating, displaying or changing Quran, surah metadata or hadith data in Muslim Buddy: the surah JSON files, hadith CSV files, SurahSeeder, VerseSeeder (Quran Foundation API), HadithSeeder, ProductionSeeder, and the pydantic content validator. Enforces content integrity and protects live production data."
license: MIT
metadata:
  author: muslim-buddy
---

# Quran and hadith data

Read `.agents/rules/islamic-content-integrity.md` first. Accuracy outranks everything else here. Never produce Quran or hadith text from model memory.

## What the data actually looks like (measured 2026-12-16)

| Source | Reality |
|---|---|
| `resources/views/quran/*.json` | 114 files, one per surah, shape `{"surah": {number, name, arabic_name, english_name, number_of_ayah, ayahs:[{number, arabic, english}]}}`. **Only 2 files are complete** (Al-Fatiha with 7 ayahs, Al-Kawthar with 3). 111 are stubs (null metadata, empty `ayahs`). Al-Baqarah has 10 ayah slots of 286, with ayahs 6 to 10 null. These JSON files are **not** the production Quran source |
| Production verses | Seeded once from the Quran Foundation public API by `VerseSeeder` (Uthmani script, English translation resource 85, optional transliteration). `VerseSeeder` stores the translator id and name (`translation_source_id`, `translation_source_name`) from `/resources/translations` on every translated verse. `ProductionSeeder` only runs it when `surahs` or `verses` is empty |
| `database/seeders/SurahSeeder.php` | static list of 114 surahs with `total_verses`; sums to 6,236. The validator uses it as the reference |
| `resources/views/hadiths/<Collection>/Chapter*.csv` | six collections: Bukhari, Muslim, AbuDaud, Tirmizi, Nesai, IbnMaja. About 33,900 valid rows across 341 CSV files (counts may drift) |
| Hadith CSV columns | `Chapter_Number, Chapter_English, Chapter_Arabic, Section_Number, Section_English, Section_Arabic, Hadith_number, English_Hadith, English_Isnad, English_Matn, Arabic_Hadith, Arabic_Isnad, Arabic_Matn, Arabic_Comment, English_Grade, Arabic_Grade` |
| Known data quality facts | numbers are floats like `1.0`; some `Hadith_number` are combined ranges (`3667-3668`, `5709-5710-5711-5712`); about 174 rows have empty English text; about 800 rows have a blank or `nan` grade; 14 repeated keys; many distinct grade strings (`Sahih - Authentic` and `Sahih-Authentic` both exist) |
| Hadith in production | not loaded by `ProductionSeeder`; `TestHadithSeeder` is sample data and excluded on purpose |

These are findings to report, not things to fix silently.

## Validate (read only, no database)

```bash
pip install pydantic            # v2
python .agents/skills/quran-hadith-data/scripts/validate_content.py            # errors fail, data defects warn
python .agents/skills/quran-hadith-data/scripts/validate_content.py --strict   # defects fail too
python .agents/skills/quran-hadith-data/scripts/validate_content.py --json
```

Models (pydantic v2): `Ayah`, `Surah`, `SurahFile`, `HadithRow`. Errors: wrong file count, duplicate or missing surah numbers, `number_of_ayah` disagreeing with `SurahSeeder`, non-contiguous ayah numbers, Quran text differing from the reviewed SHA-256 baseline, Latin letters inside Arabic text, ayahs present without names, unexpected collection folder, wrong CSV header, seeder totals not 114 and 6,236. Warnings: stubs and partial surahs, empty hadith rows, blank grades, duplicates.

The Quran text baseline is `scripts/quran-text-baseline.json`. It fingerprints each source ayah's Arabic and English fields, including null placeholders, so text-only edits are detected. It detects drift, not source authenticity. Update it only with a cited source and maintainer verification.

Run it before and after any change to these files and paste the summary in the PR. A change that increases the warning counts needs an explanation.

## Procedures

### Changing or adding Quran JSON content
1. Use the actual source recorded for the content. The default API translation resource 85 is M.A.S. Abdel Haleem; the local Al-Fatiha text has no recorded translator. Get the maintainer's confirmation before changing the canonical source or assigning missing attribution.
2. Preserve UTF-8, diacritics, ordering. Do not run formatters that normalize Unicode. Keep file indentation style (4 spaces).
3. Run the validator. Diff must contain only the intended ayahs.
4. PR includes source citation and a maintainer verification statement.

### Changing hadith CSV
1. Only the six collections. Never add a collection.
2. Do not edit text or grades to make them "consistent". Corrections need a cited source and maintainer approval, one commit per collection.
3. CSVs are tracked in git (the `.gitignore` entries for `hadiths/*/` do not apply to tracked files, and ignore rules can hide new files: check `git status` shows your new CSV).
4. `.DS_Store` files are tracked inside the data folders; do not add more.

### Seeding
- **Local / CI**: `php artisan db:seed --class=SurahSeeder` is offline. `VerseSeeder` and `SurahInfoSeeder` call `api.quran.com`; `AlFatihaVerseSeeder` is offline and enough for tests and demos.
- **Never run any seeder against the production Turso database** from an agent session. Seeders are not guaranteed idempotent (for example `HadithSeeder` creates collections before importing). If production data genuinely needs repair, follow `turso-ops` Procedure A on a branch and get explicit approval for the production step.
- `VerseSeeder` reads `QURAN_API_*` env vars and falls back to the public API if credentials are missing. It writes thousands of rows: consider the Turso write quota.
- `api.quran.com` can fail intermittently with DNS errors (`cURL error 6: Could not resolve host`). `VerseSeeder` now fetches the translation resource metadata, skips chapters whose translations are already complete, retries failed chapters up to 3 rounds, and resumes only missing rows. `SurahInfoSeeder` has no retry yet, so a partial run can leave missing descriptions; re-run and verify counts instead of assuming success.
- Re-running `VerseSeeder` starts with `updateOrCreate` for every verse, which sets `translation_english` to null before the translation pass. If the API fails mid-run, rows stay untranslated until the next successful run; verify with counts (`translation_english` not null and `translation_source_name` populated for all 6,236).

### Display
- Arabic rules (RTL, no letter-spacing, line height, fonts) are in the integrity rule and `ui-ux-refactor`.
- Show translation attribution next to translated text (recorded translator name, or "attribution not recorded" when metadata is missing). Render translated text with `translate="no"` (Quran Foundation docs ask apps to disable automatic browser translation of Translations endpoint content).
- Hadith pages must show collection, hadith number, grade (as stored) and isnad where available. An ungraded hadith is labeled "Grade not recorded", not guessed.

## Invariants to assert in tests (not text)

114 surahs; 6,236 verses; per-surah counts equal `SurahSeeder`; verse numbers contiguous; `(surah_number, verse_number)` unique; six collections; every hadith has a collection and chapter; `hadiths.english_grade` is never rewritten by application code.

## Pitfalls

- Treating the JSON stubs as truth and "completing" them from memory. Do not.
- A migration or seeder that edits `verses.arabic_text` or `hadiths.*` in production.
- Normalizing Arabic with `mb_*` or Unicode normalization functions (changes diacritics order or forms).
- Truncating text with `Str::limit` in the Quran reader.
- Sorting verses as strings (`10` before `2`). Sort by integer columns.
- Treating a partial API seed as complete after network failures. Check translation and description counts; note a `VerseSeeder` rerun resets `translation_english` during its verse pass before reimporting translations.
