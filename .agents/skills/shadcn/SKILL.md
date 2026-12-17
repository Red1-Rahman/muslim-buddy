---
name: shadcn
description: "Use only after the Muslim Buddy UI stack decision (docs/adr/0001-ui-stack.md) selects React with shadcn/ui, or when the repo contains a components.json. Covers shadcn CLI usage, composition and styling rules, Laravel and Inertia integration notes, and Arabic and accessibility constraints. Do not use for the current Blade UI."
license: MIT
metadata:
  author: shadcn (adapted for muslim-buddy)
---

# shadcn/ui (conditional)

## Gate: do not use this skill yet unless all are true

1. `docs/adr/0001-ui-stack.md` exists and chooses a React frontend with shadcn/ui (see `ui-ux-refactor`, Phase 1).
2. A `components.json` exists at the frontend root (or you are creating the frontend in an approved task).
3. The maintainer approved adding Node tooling to the repo (there is no `package.json` today) and the Docker build changes (protected path).

If a gate is not met: stop and say so. Do not run `npx shadcn@latest init` in the Laravel root "to try it". Blade-based work follows `ui-ux-refactor` Option A.

## Project facts that shape the integration

- Laravel 10.50, PHP 8.2, Blade views, hand-rolled auth closures, flash messages through `session('success')` and `$errors`, CSRF via meta tag, Alpine for interactivity.
- Production is a Docker image on Render (free plan) with no Node stage; builds must stay fast.
- Arabic Quran text and hadith content must render unchanged (`islamic-content-integrity.md`). shadcn components must not truncate, re-case, letter-space or re-order that content.
- The CLI lists a `laravel` template; initialization options and flags change often: always read the current CLI help and docs, never rely on memory.

## CLI essentials

Use the project package runner (`npx shadcn@latest`, `pnpm dlx shadcn@latest`, `bunx --bun shadcn@latest`). First get project context:

```bash
npx shadcn@latest info --json      # aliases, tailwind version, installed components, base, icon library
npx shadcn@latest docs button dialog select   # URLs for docs and examples; fetch them before writing code
npx shadcn@latest search @shadcn -q "sidebar"
npx shadcn@latest add button card --dry-run   # preview
npx shadcn@latest add button card
npx shadcn@latest add button --diff button.tsx
```

Rules: check installed components before `add`; use `--dry-run` and `--diff` before updating; never use `--overwrite` without the maintainer's approval; never fetch component source from GitHub by hand; when adding from a community registry, the registry must be named explicitly by the user; read every added file afterwards and fix imports and icon library mismatches.

Presets and switching: use `npx shadcn@latest preset decode|resolve|url|open` and `apply` rather than decoding codes yourself; ask the user how to merge (overwrite, partial, merge, skip) before switching presets.

## Principles

1. Use existing components first, then compose; do not hand-roll a styled `div` where a component exists.
2. Use built-in variants before custom styles.
3. Use semantic tokens (`bg-primary`, `text-muted-foreground`), never raw colors (`bg-emerald-600`), so dark mode and theme changes work.

## Critical rules (always enforced)

Styling and Tailwind
- `className` is for layout, not for restyling component colors or typography.
- No `space-x-*` or `space-y-*`: use `flex` with `gap-*` (`flex flex-col gap-4`).
- `size-*` when width equals height. `truncate` shorthand. Never truncate Quran or hadith text.
- No manual `dark:` color overrides; use semantic tokens.
- Conditional classes with `cn()`. No manual `z-index` on overlays (Dialog, Sheet, Popover handle it).

Forms
- Form layout uses `FieldGroup` and `Field`, not `div` plus `space-y`.
- Validation: `data-invalid` on `Field`, `aria-invalid` on the control. Disabled: `data-disabled` on `Field`, `disabled` on the control.
- 2 to 7 option sets use `ToggleGroup`; related checkboxes or radios use `FieldSet` and `FieldLegend`.
- Buttons inside inputs use `InputGroup` and `InputGroupAddon`.

Composition
- Items live inside their group (`SelectItem` in `SelectGroup`, and so on).
- `Dialog`, `Sheet`, `Drawer` always have a title (`sr-only` if hidden).
- Cards use full composition (`CardHeader`, `CardTitle`, `CardDescription`, `CardContent`, `CardFooter`).
- `TabsTrigger` inside `TabsList`. `Avatar` always has `AvatarFallback`.
- Callouts use `Alert`, empty states use `Empty`, separators use `Separator`, loading uses `Skeleton`, status chips use `Badge`.
- Button has no loading prop: compose with `Spinner`, `data-icon` and `disabled`.
- Toasts follow the project's base (`sonner` for Radix and React Aria bases; check `info` output).

Icons
- Icons inside `Button` use `data-icon="inline-start"` or `"inline-end"` and no sizing classes. Pass icons as component references, not string keys. Use the project's `iconLibrary`.

Note: the upstream skill also documents chat primitives and UI SDK specifics. They are out of scope for Muslim Buddy and were intentionally left out. Read the upstream docs through `npx shadcn@latest docs` if ever needed.

## Laravel and Inertia integration notes

- Server validation errors arrive as `errors` props: map them to `Field data-invalid`, `aria-invalid` and `FieldDescription`.
- CSRF: Inertia handles the XSRF cookie; plain `fetch` calls must send `X-XSRF-TOKEN` or the meta token.
- Routes: expose named routes to the frontend (for example Ziggy); do not hardcode URLs.
- Flash messages: share `session('success')` and errors through Inertia shared props and render with `Alert` or toast.
- Auth routes are closures in `routes/auth.php`; moving them into controllers is a prerequisite for clean Inertia pages.
- Keep Arabic text in elements with `lang="ar" dir="rtl"` and the Arabic font class; verify shadcn components in RTL contexts (popovers, dropdown alignment, `inline-start` and `inline-end` icons).
- Bundle size and free-tier build time matter: lazy-load heavy pieces (charts) and avoid adding `add --all`.

## Workflow for each migrated page

1. Baseline screenshots and content-integrity test exist (`playwright-e2e`).
2. `info`, then `docs` for each component, then `add`.
3. Build the page from components; map every old form field and route one to one.
4. Run Playwright content-integrity, a11y and visual diffs; approve intended diffs.
5. Remove the old Blade view only after the React page passes parity and the maintainer agrees; keep the route and name stable.

## Design system from a spec

If the maintainer provides a brand spec or `DESIGN.md`: map its tokens to the CSS variables in the project's Tailwind CSS file (never create a second global CSS file), pin radius, fonts and control heights together, restyle components by editing variants, and verify in a browser at 390 and 1440 px with no horizontal overflow and in dark mode.
