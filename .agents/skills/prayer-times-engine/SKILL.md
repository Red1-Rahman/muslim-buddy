---
name: prayer-times-engine
description: "Use when reading, changing, testing or debugging prayer time calculation in Muslim Buddy: app/Services/Prayer (PrayerTimes, CalculationMethod, CalculationParameters), app/Services/Astronomy (Meeus algorithms), calculation methods, madhab (Asr), timezone handling, forbidden times, high latitude behavior, accuracy tests against published timetables, and the prayer logging date logic in PrayerController."
license: MIT
metadata:
  author: muslim-buddy
---

# Prayer times engine

Protected path: `app/Services/Prayer/**` and `app/Services/Astronomy/**`. Changes need maintainer approval and a cited reference. Read `islamic-content-integrity.md`.

## Architecture (verified)

- `Astronomy/`: `Astronomical.php` (core formulas), `Coordinates`, `SolarCoordinates`, `SolarTime`, `MathUtils`. A port of Jean Meeus, *Astronomical Algorithms* (PDF in `reference books/`), in the style of the Adhan library family.
- `Prayer/CalculationMethod.php`: static factories returning `CalculationParameters`: muslimWorldLeague, egyptian, karachi, ummAlQura, dubai, northAmerica, kuwait, qatar, singapore, tehran, turkey, moonsightingCommittee, other.
- `Prayer/CalculationParameters.php`: `method`, `fajrAngle`, `ishaAngle`, `ishaInterval`, `maghribAngle`, `methodAdjustments` (per prayer minutes), `madhab` (`Shafi` shadow 1, `Hanafi` shadow 2), `highLatitudeRule` (default `MiddleOfTheNight`).
- `Prayer/PrayerTimes.php`: constructor `(Coordinates, DateTime, CalculationParameters)`; public times `fajr, sunrise, dhuhr, asr, maghrib, isha`; methods `currentPrayer()`, `nextPrayer()`, `isForbiddenTime()`, `toArray()`.
- `PrayerController::index` maps the user's `calculation_method` string via `lcfirst()` onto the factory method name, sets `madhab`, defaults location to Dhaka (23.8103, 90.4125) when the user has none, and builds the date in the user's timezone. `PrayerController::test` is a developer page with six reference cities (Dhaka/Karachi, Mecca/UmmAlQura, London/MWL, Gaza/Egyptian, Cairo/Egyptian, Istanbul/Turkey). `apiPrayerTimes` serves `POST /api/prayer-times`.

## Rules

1. Do not change formulas, angles, adjustments or defaults without a citation: Meeus for astronomy, the issuing authority for method angles (MWL, Egyptian General Authority, Karachi University of Islamic Sciences, Umm al-Qura, and so on). Put the citation in a code comment and the PR.
2. Accuracy changes are verified against a **published timetable** for a named place, date and method. Do not compare to your own output.
3. Prayer time differences of about a minute are rounding. Larger differences need explanation (method, madhab, adjustment, timezone/DST, elevation, high latitude).
4. Do not add methods or rename factories without updating the profile validation list (`ProfileController` `in:` rule) and the Blade select.
5. The `lcfirst($methodName)` mapping is fragile: `MuslimWorldLeague` becomes `muslimWorldLeague` (exists), `UmmAlQura` becomes `ummAlQura` (exists). A new method name must match its factory exactly.

## Known gaps (verify, do not assume)

- `highLatitudeRule` is declared on `CalculationParameters`. Confirm `PrayerTimes` applies it. Fajr/Isha at high latitudes in summer (London, northern Europe) may be undefined without it. Add tests that document current behavior before changing it.
- Date/time zone: prayer times use the user's `timezone`; prayer log rows use `now()->toDateString()` in the app timezone. For users outside the app timezone the log date can differ from the date of the displayed times, most visibly around Fajr (Dhaka is UTC+6). Fix by deriving the date from `now($user->timezone)`; add a test first.
- `PrayerLog::isOnTime()` is a stub returning true; `on_time` currently comes from the form. Do not present it as verified.
- `auto_mark_prayers`, `prayer_notifications`, `reminder_minutes` are stored preferences; confirm whether any feature uses them before documenting behavior.
- Elevation, Moonsighting Committee seasonal adjustments and Ramadan Isha tweaks (Umm al-Qura) may be simplified. Check before claiming parity with other apps.

## Writing an accuracy test

```php
// Source: <authority>, timetable for Dhaka, 2026-03-20, University of Islamic Sciences Karachi method, Hanafi asr.
// Retrieved: <date>. URL: <url>
$times = new PrayerTimes(new Coordinates(23.8103, 90.4125),
    new DateTime('2026-03-20', new DateTimeZone('Asia/Dhaka')), $params);
$this->assertEqualsWithDelta(
    Carbon::parse('2026-03-20 04:34', 'Asia/Dhaka')->timestamp,
    $times->fajr->getTimestamp(),
    60,   // one minute tolerance
);
```

Fill the expected values from the source document. Cover each method you touch, both madhabs for Asr, a DST city, the equator, and a high latitude city in summer and winter.

## Debugging wrong times

1. Reproduce through `/prayers?date=YYYY-MM-DD` (the controller accepts a `date` input) with the user's method, madhab, coordinates and timezone, or write a unit test.
2. Check inputs first: latitude and longitude sign (west and south are negative), timezone, method string, madhab.
3. Compare with the published timetable for the same method. Same method but different minutes: check adjustments.
4. Check DST: `DateTime` with the correct `DateTimeZone` handles it; naive UTC offsets do not.
5. Only then look at the astronomy layer.

## Display notes

- Show the method and madhab used next to the times; users compare with their local mosque timetable.
- Never present times as a religious ruling. Local mosque timetables take precedence; add a short note.
- Forbidden (makruh) prayer times are computed by `isForbiddenTime()`; present neutrally.
