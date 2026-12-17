# Frontend rules for the current Blade UI

These describe the UI **as it is today**, so small edits stay consistent. A large UI overhaul is planned: use the `ui-ux-refactor` skill for that, and do not start piecemeal restyling inside feature PRs.

## Current state (verified)

- Views in `resources/views/`. Main shell: `layouts/app.blade.php` (nav, flash messages, footer, `@stack('styles')`, `@stack('scripts')`). Auth pages use `components/guest-layout.blade.php`. `welcome.blade.php` has its own `<head>`.
- Styling: Tailwind through `https://cdn.tailwindcss.com` (the in-browser JIT build, not for production, loaded on every page), Alpine via `cdn.jsdelivr.net/npm/alpinejs@3.x.x` (floating version), Font Awesome 6.4.0 from cdnjs. Fonts: Inter and Amiri via Google Fonts `@import`; auth views use Figtree from bunny.net.
- No `package.json`, no Vite, no compiled CSS, no JS bundle. Inline `<script>` blocks in views use `fetch` and Alpine `x-data`.
- Brand: logo SVGs in `public/` (`Muslim Buddy.svg`, `Quran Circular Cropped.svg`). Nav brand color is `emerald-600`; links elsewhere use `indigo-600`. Inconsistent, to be settled by the refactor.
- The `.arabic-text` class (Amiri, 1.75rem, line-height 2.5rem, `direction: rtl`) is defined in the layout `<style>`.
- `resources/views/quran/*.json` and `resources/views/hadiths/**/*.csv` are data files stored inside the views directory. They are not views. Do not move them without a plan (seeders read them).

## Rules for edits now

1. Extend `layouts/app.blade.php`; do not create a second layout.
2. Use existing Tailwind utility patterns and card styles from neighboring views. Do not introduce new color families.
3. Escape output with `{{ }}`. Use `@csrf` on every form. Use `@method('PUT')` as existing forms do.
4. Interactivity: Alpine `x-data` for local state, small `fetch` calls with the CSRF header for AJAX. Do not add jQuery or a new framework.
5. Put page-specific scripts in `@push('scripts')`, styles in `@push('styles')`.
6. Icons: Font Awesome classes (`fas fa-...`). Add `aria-hidden="true"` to decorative icons and a text label for icon-only buttons.
7. Accessibility minimums for any new UI: visible label for each input, `alt` text, 4.5:1 text contrast, 44px minimum touch targets on mobile, keyboard reachable controls, `aria-live="polite"` for async status updates.
8. Mobile first. Prayer times and Quran reading are mostly used on phones.
9. Arabic text follows `islamic-content-integrity.md`.
10. Do not put database queries in Blade. Controllers pass prepared data.
11. Do not add decorative or "Islamic-themed" clip art. Use the supplied logo assets.

## User preferences that affect rendering

| Column | Values | Effect |
|---|---|---|
| `arabic_text_size` | small, medium, large | Arabic font size in the Quran reader |
| `quran_translation` | english, arabic, both | which text blocks to show |
| `enable_night_mode` | bool | dark theme (current implementation is partial, check before relying on it) |
| `daily_verse_goal` | 1 to 100 | goal progress UI |
| `calculation_method`, `madhab`, `timezone`, location | see conventions | prayer times |

## Before you change any layout markup

Check whether Playwright baselines exist (`e2e/` directory, `playwright-e2e` skill). If they do, run them before and after and include screenshots in the PR.
