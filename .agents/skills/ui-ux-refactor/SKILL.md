---
name: ui-ux-refactor
description: "Use for the planned Muslim Buddy UI and UX overhaul: choosing the frontend stack (Blade components versus React with shadcn/ui), replacing the Tailwind CDN, design tokens, Arabic and Bengali typography, mobile-first prayer and Quran screens, dark mode, accessibility (WCAG 2.2 AA), page-by-page migration order and visual parity verification. Also use for any new page or component design."
license: MIT
metadata:
  author: muslim-buddy
---

# UI and UX refactor

Product: a daily worship companion used mostly on phones, by Muslims who check prayer times, log prayers, read and memorize Quran, study hadith and calculate Zakat. Tone: calm, respectful, clear, unhurried. Not a game, not a dashboard of vanity metrics.

Before anything: read `.agents/rules/frontend-blade.md` (current state), `.agents/rules/islamic-content-integrity.md` (Arabic rules), `.agents/rules/security.md` (privacy). If a general `frontend-design` skill exists in your environment, use it for aesthetic direction (distinct palette, type, layout, restraint). The constraints in this file win over it.

## Phase 0: baseline before touching UI

1. Create the Playwright baseline (see `playwright-e2e`): screenshots of every route at 390, 768 and 1440 px, plus the content-integrity test (Arabic text snapshot) and axe scans. Commit baselines on the harness branch **before** the first UI change.
2. Record current behavior in a short `docs/ui-inventory.md`: routes, views, JS behaviors (fetch calls, Alpine components). The inventory below is the starting point.

### Screen inventory (from the repo)

| Area | Views | Size (lines) | Notes |
|---|---|---|---|
| Shell | `layouts/app`, `components/guest-layout`, `welcome` | 139 / small / 133 | three different `<head>`s, two font stacks |
| Auth | `auth/login, register, forgot-password, reset-password` | 60 to 95 | Google and Quran.Foundation sign-in |
| Dashboard | `dashboard` | 567 | largest view, stats, goals, streaks |
| Prayers | `prayers/index, statistics, test` | 271 / 240 / 74 | `test` is a dev page |
| Quran | `quran/index, show, search, reviews, statistics` | 130 / 217 / 132 / 205 / 206 | reader, progress states, audio |
| Hadith | `hadith/index, show` | 242 / 245 | search, grades, progress |
| Zakat | `zakat/calculator` | 287 | forms with live calculation |
| Profile | `profile/show, edit` | 246 / 325 | many preference controls |
| Leaderboard | `leaderboard/index` | 163 | privacy-sensitive; `user-stats` view missing |

## Phase 1: decide the stack (write an ADR, do not drift)

Create `docs/adr/0001-ui-stack.md` with the decision and reasons. Options:

| Option | What it is | Pros | Cons |
|---|---|---|---|
| **A. Blade + compiled Tailwind + Blade components (shadcn-style tokens)** | Keep server-rendered Blade and Alpine. Add Vite or the Tailwind CLI, build CSS, create anonymous Blade components (`<x-ui.button>`) that follow shadcn/ui conventions (CSS variable tokens, `cva`-like variants as component props) | Incremental, page by page; no framework rewrite; small JS; works with the Docker image plus one Node build stage; low risk on a live app | Not literally shadcn/ui; you write or adapt each component. A framework-agnostic shadcn port (for example Basecoat UI) may reduce work: verify its maintenance, license and Blade/Alpine fit before adopting |
| **B. Inertia + React + shadcn/ui** | Laravel stays as backend, views become React pages, shadcn CLI manages components (`shadcn init --template laravel` is available in the CLI) | Real shadcn/ui, large ecosystem, typed components | Big-bang rewrite of ~20 views and their JS; needs Node build in Docker and on Render free tier build time; Laravel 10 + Inertia compatibility to verify; auth closures and flash messages must be re-plumbed; higher regression risk with live users |
| **C. Livewire or other server components** | server-driven components | less JS | not shadcn; another dependency |

Default recommendation: **A first**. Design tokens use the shadcn naming (`--background`, `--foreground`, `--primary`, `--muted`, `--border`, `--ring`, `--radius`), so a later move to B is mostly a re-implementation of components, not a redesign. Choose B only if the maintainer explicitly wants React. If B is chosen, switch to the `shadcn` skill and treat the migration as a separate project with a feature-flagged cutover.

Whatever is chosen, run the decision past the maintainer before installing packages.

## Phase 2: foundation (no visible redesign yet)

1. **Build pipeline**: replace the Tailwind CDN script with a compiled stylesheet (the CDN build is not meant for production and costs a large JS download on every page). Add a Node build stage to the Dockerfile **only after** approval (protected path). Pin Alpine to an exact version (it is `3.x.x` floating today). Commit lockfiles.
2. **Single layout**: one base layout with the shared `<head>` (meta, fonts, CSRF, theme script) used by app, guest and welcome pages.
3. **Fonts**: self-host or preconnect. Latin: one family. Arabic: keep a Naskh face with full Uthmani diacritics (Amiri today, verify coverage of all marks used). Bengali: a Bengali-capable family with `lang="bn"`. Use `font-display: swap`, subset where possible. Remove the second Latin family (Figtree).
4. **Icons**: Font Awesome 6.4 from a CDN loads a large CSS and font set. Move to inline SVG icons (Lucide, shadcn's default, or Heroicons) with `aria-hidden`.
5. **Tokens**: define CSS variables for color, radius, spacing, type scale, shadows, for light and dark. Derive the brand from `public/Muslim Buddy.svg` (emerald is in use). Resolve the `indigo` link color versus `emerald` brand inconsistency. Check every foreground and background pair for 4.5:1 (text) and 3:1 (UI components).
6. **Components** in `resources/views/components/ui/` (Option A): button, input, label, select, checkbox, switch, card, badge, alert, tabs, dialog, dropdown, progress, skeleton, empty-state, tooltip. Props for variants and sizes, slots for content, `$attributes->merge()` for class overrides, Alpine for behavior. Document each in a small gallery route restricted to local env.

## Phase 3: page migration order

Shell and navigation, auth pages, dashboard, prayers, Quran (index, then reader, then reviews and statistics), hadith, Zakat, profile, leaderboard. One page (or one tightly related set) per PR, each with before and after screenshots and green Playwright content-integrity and a11y tests.

## Design direction for this product

- **Prayers screen** is the hero of the app. Lead with the *next prayer* and a countdown, current time zone and date (Gregorian, optionally Hijri if a verified source is added), then the five prayers as a clear list. Completion is one tap with immediate feedback (optimistic update plus `aria-live` confirmation). Quality flags (on time, in congregation, at the mosque) appear as progressive disclosure, not three extra buttons per row. Show method and madhab used.
- **Quran reader**: reading comfort first. Arabic large, generous line height (2.2 or more), constrained line length, respect `arabic_text_size` and `quran_translation`. Verse actions (read, understood, memorized) are secondary and reachable with the thumb. Sticky, unobtrusive audio player. No auto-advancing, no surprise scroll. Show progress quietly.
- **Hadith**: collection, number and grade are first-class metadata. Grade badge uses text plus color (never color alone). "Grade not recorded" is an explicit state.
- **Dashboard**: a calm daily summary: next prayer, today's prayers done, today's verse goal, review due count, streak. Avoid noisy charts and loud gamification.
- **Streaks and points**: encouraging copy. Losing a streak is not shaming; offer a gentle restart message. No confetti or slot-machine mechanics around worship.
- **Leaderboard**: move toward opt-in visibility with display name or anonymity (security rule). Never expose location or detailed prayer logs.
- **Zakat**: clear step-by-step inputs, units and currency visible, results explained, madhab nisab shown, a plain note that this is a calculator and not a ruling.
- **Empty and error states**: warm, specific, with a next action. Generic server errors never show internals.
- **Copy**: plain, respectful, short. Avoid exclamation-heavy or gamey phrasing. Include Bengali localization readiness (`translation_bengali` exists; consider a UI locale later, structure strings for it).
- **Avoid decorative clichés**: no generic crescent-and-mosque clip art, no gold gradient wash, no ornamental borders as filler. If geometric pattern is used, it is subtle, purposeful and sparing. Spend boldness in one place.

## Responsive and mobile

- Design at 390 px first, then 768 and 1440. Bottom navigation or a compact top bar on mobile; the current desktop top nav with six links plus points, streak and menu overflows on small screens.
- Touch targets 44 px minimum, 8 px spacing. Sticky elements must not hide content or conflict with the iOS home indicator (`env(safe-area-inset-*)`).
- Data lightness: Render free tier cold starts are slow; keep first paint small (no unused JS, no layout shift, skeletons for slow parts).

## Dark and night mode

`users.enable_night_mode` exists and the current implementation is partial. Implement theme tokens once: respect the saved preference, fall back to `prefers-color-scheme`, apply before first paint (inline script in `<head>`) to avoid a flash. Arabic text contrast in dark mode needs separate verification (thin strokes on dark backgrounds).

## Accessibility (WCAG 2.2 AA minimum)

- Landmarks (`header`, `nav`, `main`, `footer`), skip link, one `h1` per page, logical heading order.
- All inputs have visible labels, errors are associated (`aria-describedby`), required state exposed.
- Visible `:focus-visible` rings, full keyboard operation, no keyboard traps in menus and dialogs, Escape closes overlays, focus returns to the trigger.
- Contrast as above; never color alone for state (completed, due, grade).
- `prefers-reduced-motion` respected; no autoplay audio.
- Arabic: `lang="ar" dir="rtl"`; Bengali: `lang="bn"`; mixed content isolated with `<bdi>` or `dir="auto"` where needed.
- Icon-only buttons have accessible names. Decorative icons are `aria-hidden`.
- Async updates announce via `aria-live="polite"`.

## Verification checklist per PR

- [ ] Playwright: content-integrity test unchanged and green (Arabic and translation text identical)
- [ ] Playwright: axe scan has no serious or critical violations on touched pages
- [ ] Screenshots at 390 and 1440 attached; intentional visual diffs approved and baselines updated in a separate commit
- [ ] Keyboard-only walkthrough done
- [ ] Contrast of new tokens verified
- [ ] No new CDN script or unpinned dependency
- [ ] No inline queries or logic added to Blade
- [ ] No behavior change in controllers unless the PR says so
- [ ] Lighthouse mobile run recorded (performance and accessibility), not regressed

## Do not

- Do not restyle piecemeal in feature PRs.
- Do not change Arabic strings, verse order, hadith grades or numbers while refactoring markup.
- Do not remove a form field or route because "the new design does not need it"; check controllers and tests first.
- Do not introduce a second component library next to the first.
- Do not leave both old and new components for the same job after a page is migrated.

## Prompts you can reuse

**Page migration**
> Migrate `resources/views/prayers/index.blade.php` to the new component set from the ADR. First run the Playwright baseline for this page and save screenshots. Keep every route, form field name and JS behavior. Use tokens only (no raw hex or arbitrary Tailwind colors). Follow `.agents/skills/ui-ux-refactor/SKILL.md` and `islamic-content-integrity.md`. Finish with the verification checklist and attach screenshots at 390 and 1440 px.

**Component**
> Create `<x-ui.button>` with variants default, secondary, outline, ghost, destructive and sizes sm, md, lg, icon. It must merge extra classes, support `disabled` and a loading state with `aria-busy`, and show a visible focus ring. Add it to the local-only component gallery and a Playwright a11y test.

**Audit**
> Audit the Quran reader for accessibility and Arabic typography against `ui-ux-refactor`. Report findings with file and line, severity and a suggested fix. Do not change code.
