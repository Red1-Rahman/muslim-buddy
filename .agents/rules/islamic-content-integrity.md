# Islamic content integrity (always on)

The value of this app is accuracy. A wrong ayah, a misattributed hadith or a mis-graded narration is a serious defect, not a typo.

## Never

- Never type, paraphrase, "fix", complete or translate Quran text, hadith text, isnad, grades or du'a from model memory. Models make confident mistakes in Arabic and in attribution.
- Never change Arabic diacritics (tashkeel), ordering, verse boundaries or numbering to "clean up" or because a linter or formatter suggested it.
- Never add a hadith collection beyond the six accepted ones: Sahih al-Bukhari, Sahih Muslim, Sunan Abi Dawud, Jami' at-Tirmidhi, Sunan an-Nasa'i, Sunan Ibn Majah.
- Never invent or alter a hadith grade. Preserve grades exactly as published in the data (the CSVs contain many forms: Sahih, Hasan, Daif, Maudu, Munkar, Shadh, "in chain" variants, and about 800 rows with a blank grade). Do not "upgrade", fill in or normalize grades in code or data. A missing grade is shown as ungraded, never guessed.
- Never issue a fiqh ruling in UI copy, comments or tests. The Zakat calculator presents formulas and published nisab thresholds by madhab; it is not a fatwa.
- Never use generated placeholder verses or hadith ("lorem ipsum") in production seeders. `TestHadithSeeder` is test data only and is excluded from `ProductionSeeder` on purpose. Keep it that way.

## Always

- Changes to `resources/views/quran/*.json`, `resources/views/hadiths/**`, the Quran seeders, surah metadata, or hadith grading require: a source citation in the PR, the validation script output (`quran-hadith-data` skill), and a human verification statement from the maintainer.
- Keep invariants: 114 surahs, 6,236 verses, per-surah ayah counts, contiguous verse numbers, six collections.
- Preserve text byte-for-byte when moving or reformatting data. Compare hashes or run the content validator before and after.
- Prayer times: do not change astronomical algorithms or method parameters without a cited reference (Meeus, *Astronomical Algorithms*, is in `reference books/`; method angles from the issuing authority). Add a regression test with a published timetable.
- Display respectfully: complete honorifics as in the source data (for example the Prophet's name followed by the salutation), no truncation of verses with ellipses in the Quran reader, no decorative reordering.
- Attribute translations wherever translated text appears. `VerseSeeder` defaults to Quran Foundation translation resource 85, identified by the API as M.A.S. Abdel Haleem. It is not Dr. Mustafa Khattab or Hilali and Khan.
- `VerseSeeder` stores the translation source id and translator name (`verses.translation_source_id`, `verses.translation_source_name`) from the API `resources/translations` metadata. Views display the recorded translator next to translated text. Rows without recorded metadata (for example `AlFatihaVerseSeeder` output) display "attribution not recorded"; do not assign an author to them until their source is verified.
- Per Quran Foundation API docs, show "Quran data provided by Quran Foundation" in a clearly accessible location (currently the app footer) and keep each translation credited to its translator. The docs also ask apps to disable automatic browser translation of Translations endpoint content; translated text is rendered with `translate="no"`.

## Arabic rendering rules (UI)

- Arabic blocks: `lang="ar"`, `dir="rtl"`, a font that supports full Uthmani diacritics (Amiri is in use). Do not apply `letter-spacing`, `text-transform` or italic to Arabic: it breaks letter joining.
- Generous line height (at least 2.2 for Arabic body text at reading size). Never clip diacritics with `overflow: hidden` and tight line boxes.
- Respect the user's `arabic_text_size` preference (small, medium, large) and `quran_translation` preference (english, arabic, both).
- Bengali content (`translation_bengali`) needs a Bengali-capable font and `lang="bn"`.
- A UI refactor must leave verse text DOM content identical. Verify with the Playwright content-integrity test.

## Tone

Calm, respectful, encouraging. Avoid guilt, shaming or competitive pressure around worship (streak-loss warnings should be gentle; leaderboards should be optional and respectful). No gambling-style or casino-style reward mechanics.

## Translation source

The Quran Foundation API reports translation resource 85 as M.A.S. Abdel Haleem at `https://api.quran.com/api/v4/resources/translations`. `VerseSeeder` uses resource 85 by default, but the ID is configurable. Keep the displayed attribution aligned with the actual resource used. The translator of the hardcoded Al-Fatiha seed and local JSON text is not recorded; do not infer it from the API default.

The validator keeps committed SHA-256 baselines for the English and Arabic text in the local Quran JSON files. These detect unreviewed drift, not source authenticity. Update those baselines only alongside a cited source and maintainer verification.
