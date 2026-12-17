# Database schema reference

Source: schema dump from the production Turso database provided by the maintainer on 2026-12-16 (the dump includes the `qf_*` columns that the old agent file lacked). Refresh with the `turso-ops` skill: `SELECT name, sql FROM sqlite_master WHERE type IN ('table','index') ORDER BY name`.

Engine is SQLite semantics (libSQL). Types are SQLite affinities. Laravel `date`/`datetime` columns appear as `numeric`; values are strings: dates `Y-m-d`, datetimes `Y-m-d H:i:s`. Booleans are integers 0/1. Date comparisons are string comparisons, so keep formats exact.

Do not rebuild tables by pasting the dump. The `prayer_logs` and `user_hadith_progress` DDL in the dump has mangled trailing text after a CHECK constraint (an artifact of SQLite table rebuilds with Laravel enums). Schema changes go through migration files only.

## Irreplaceable user data (never delete, never truncate, never reseed)

| Table | Purpose | Key facts |
|---|---|---|
| `users` | accounts, prefs, points | `email` unique, `google_id` unique, `qf_user_id` unique. Holds `total_points`, `prayer_streak`, `last_prayer_date`, location, `calculation_method` (default `MuslimWorldLeague`), `madhab` (default `Shafi`), `timezone` (default `UTC`), prefs `quran_translation` (default `both`), `arabic_text_size` (`medium`), `daily_verse_goal` (5), `enable_night_mode`, `auto_mark_prayers`, `congregation_points_bonus`, `prayer_notifications`, `reminder_minutes`, zakat fields, `qf_user_id`, `qf_email`, `qf_profile_synced_at` |
| `prayer_logs` | one row per user, date, prayer | unique (`user_id`,`prayer_date`,`prayer_name`); `prayer_name` CHECK in fajr, dhuhr, asr, maghrib, isha; `is_completed`, `completed_at`, `on_time`, `in_congregation`, `at_mosque`, `points_earned` |
| `user_verse_progress` | per verse reading and memorization state | unique (`user_id`,`verse_id`); `is_read`, `is_understood`, `is_memorized` with `*_at` timestamps; `review_count`, `last_reviewed_at`, `next_review_at` (spaced review) |
| `user_hadith_progress` | per hadith status | unique (`user_id`,`hadith_id`); `status` CHECK in not_read, read, memorized; `notes` |
| `daily_goals` | per user per day | unique (`user_id`,`goal_date`); `target_verses`, `verses_completed`, `all_prayers_completed` |
| `personal_access_tokens` | Sanctum | |
| `password_reset_tokens` | | |
| `sessions` | exists, but `SESSION_DRIVER=file` in production | |

All user tables reference `users(id)` with `ON DELETE CASCADE`. Deleting a user deletes their history.

## Static content (reseedable from data files or APIs, but still do not wipe in production)

| Table | Purpose | Key facts |
|---|---|---|
| `surahs` | 114 rows | `surah_number` unique; `name_arabic`, `name_english`, `name_transliteration`, `total_verses`, `revelation_type`, `revelation_order`, `description` |
| `verses` | 6236 rows | unique (`surah_number`,`verse_number`); `arabic_text`, `transliteration`, `translation_english`, nullable `translation_source_id` and `translation_source_name` (added by `2026_12_17_000001_add_translation_attribution_to_verses_table`; translator name from Quran.com `resources/translations`), `translation_bengali`, `juz`, `page`, `revelation_type`. No FK to `surahs`; join on `surah_number` |
| `hadith_collections` | six collections | `name`, `name_arabic`, `is_verified`, `accuracy_percentage` |
| `hadith_chapters` | | FK `collection_id` |
| `hadith_sections` | | FK `chapter_id` |
| `hadiths` | | FK `collection_id`, `chapter_id`, nullable `section_id`; `hadith_number`; English and Arabic `hadith`, `isnad`, `matn`; `arabic_comment`; `english_grade`, `arabic_grade`. Indexes on grade, number, (collection, chapter) |

Note: the production `ProductionSeeder` seeds only surahs, verses and surah info. Hadith data in production was loaded separately; do not assume `db:seed` populates it.

## Indexes that matter for query design

- `prayer_logs`: (`user_id`,`prayer_date`), `prayer_date`, `user_id`, unique triple.
- `user_verse_progress`: (`user_id`,`is_memorized`), `user_id`, unique pair. There is NO index on `next_review_at` or `is_read`.
- `verses`: `juz`, `surah_number`, unique pair.
- `hadiths`: `english_grade`, `hadith_number`, (`collection_id`,`chapter_id`). `LIKE '%term%'` searches over hadith and verse text cannot use indexes: they scan every row and consume the free-tier read quota.

## Migration rules (details in `turso-ops`)

- Allowed: `ADD COLUMN` that is nullable or has a default; new tables; new indexes.
- Needs explicit human approval: dropping or renaming columns or tables, changing types or CHECK constraints (SQLite rebuilds the table), data backfills.
- Every `down()` in existing migrations drops things. Never run `migrate:rollback` against production.
- Existing migration files are history. Never edit or delete a migration that has run in production.
