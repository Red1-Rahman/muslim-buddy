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
- Attribute translations. The README names Dr. Mustafa Khattab (*The Clear Quran*). Show attribution where translation text appears.

## Arabic rendering rules (UI)

- Arabic blocks: `lang="ar"`, `dir="rtl"`, a font that supports full Uthmani diacritics (Amiri is in use). Do not apply `letter-spacing`, `text-transform` or italic to Arabic: it breaks letter joining.
- Generous line height (at least 2.2 for Arabic body text at reading size). Never clip diacritics with `overflow: hidden` and tight line boxes.
- Respect the user's `arabic_text_size` preference (small, medium, large) and `quran_translation` preference (english, arabic, both).
- Bengali content (`translation_bengali`) needs a Bengali-capable font and `lang="bn"`.
- A UI refactor must leave verse text DOM content identical. Verify with the Playwright content-integrity test.

## Tone

Calm, respectful, encouraging. Avoid guilt, shaming or competitive pressure around worship (streak-loss warnings should be gentle; leaderboards should be optional and respectful). No gambling-style or casino-style reward mechanics.

## Open question for the maintainer

`CONTRIBUTING.md` instructs contributors to verify Quran text against *The Noble Quran* (Hilali and Khan), while the README and `reference books/` use *The Clear Quran* (Khattab). Pick one canonical translation source and align the docs. Agents must not choose.
