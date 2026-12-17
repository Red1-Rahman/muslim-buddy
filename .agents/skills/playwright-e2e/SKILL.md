---
name: playwright-e2e
description: "Use to create, run or debug Playwright browser tests for Muslim Buddy: the isolated e2e project, safe SQLite test server, seeding, login state, visual regression baselines captured before the UI refactor, Arabic content-integrity snapshots, axe accessibility scans, mobile viewports, flaky test diagnosis, and reusable prompts for agents. Also use before any UI change to capture a baseline."
license: MIT
metadata:
  author: muslim-buddy
---

# Playwright end-to-end testing

Purpose: (1) lock current behavior and appearance before the UI refactor, (2) prove each refactor PR keeps functionality, Arabic content and accessibility intact, (3) catch regressions PHPUnit cannot see (Alpine, `fetch`, CDN assets, layout).

## Safety rules

1. **The e2e server uses a throwaway SQLite file, never Turso.** The global setup must refuse to run if `TURSO_DB_URL` is set or if the database path is not the e2e file. `migrate:fresh` is only ever run against that file.
2. No real accounts, no production URL as `baseURL`, no scraping of the live site from CI.
3. External services are not contacted: no Quran.Foundation login, no Google login. Test those flows with HTTP fakes in PHPUnit, not in the browser. Audio and nisab fetches fail soft; assert the fallbacks.
4. Do not commit `e2e/node_modules`, `test-results`, `playwright-report`, auth state files. Do commit approved screenshot baselines.

## Layout

Standalone Node project in `e2e/` (the Laravel app has no `package.json`; keep it that way until the UI stack ADR says otherwise). Exclude `e2e` from the Docker context.

```
e2e/
  package.json
  playwright.config.ts
  global-setup.ts
  .auth/                     (gitignored)
  tests/
    smoke.spec.ts
    prayers.spec.ts
    quran.spec.ts
    hadith.spec.ts
    zakat.spec.ts
    profile.spec.ts
    a11y.spec.ts
    content-integrity.spec.ts
    visual.spec.ts
    <spec>.spec.ts-snapshots/ (committed Playwright baselines)
```

`e2e/package.json`:

```json
{
  "name": "muslim-buddy-e2e",
  "private": true,
  "scripts": {
    "test": "playwright test",
    "test:update": "playwright test --update-snapshots",
    "report": "playwright show-report"
  },
  "devDependencies": {
    "@axe-core/playwright": "^4",
    "@playwright/test": "^1"
  }
}
```

Pin exact versions when you generate the lockfile. Install: `cd e2e && npm ci && npx playwright install --with-deps chromium`.

## The Turso package and the e2e server

The Turso Laravel package is auto-discovered and replaces the DB connection factory for every connection, so the app server needs the `libsql` PHP extension even for SQLite. For e2e (local and CI) exclude it from discovery **without committing the change**:

```bash
backup=$(mktemp)
cp composer.json "$backup"
restore_composer() {
  if [ -f "$backup" ]; then
    cp "$backup" composer.json
    rm "$backup"
    composer dump-autoload
  fi
}
trap restore_composer EXIT
composer config extra.laravel.dont-discover '["tursodatabase/turso-driver-laravel"]' --json
composer dump-autoload
# Restore now; the EXIT trap also restores it if a command above fails.
restore_composer
trap - EXIT
```

Save the backup before changing Composer configuration. Do not use `git checkout` to clean up this temporary change.

Verified on the real app: with this setting and no extension, `migrate:fresh --seed --seeder=SurahSeeder`, `/`, `/login` and `/health` all work on SQLite. CI does this in the `e2e` job. Never commit that `composer.json` change (it would alter production driver registration).

## Test database and seeder

Add `database/seeders/E2ESeeder.php` (offline, deterministic):

```php
class E2ESeeder extends Seeder
{
    public function run(): void
    {
        $this->call([SurahSeeder::class, AlFatihaVerseSeeder::class]);   // offline seeders only

        User::factory()->create([   // requires database/factories/UserFactory.php
            'name' => 'E2E User',
            'email' => 'e2e@example.test',
            'password' => 'e2e-password-123',   // 'hashed' cast on the model hashes it
            'latitude' => 23.8103, 'longitude' => 90.4125, 'location_name' => 'Dhaka',
            'timezone' => 'Asia/Dhaka', 'calculation_method' => 'Karachi', 'madhab' => 'Hanafi',
        ]);
    }
}
```

Never use `VerseSeeder` or `SurahInfoSeeder` here: they call external APIs.

## Config and guarded setup

`global-setup.ts`:

```ts
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';

export default async function globalSetup() {
  const dbFile = path.resolve(__dirname, '../database/e2e.sqlite');
  const configCache = path.resolve(__dirname, '../bootstrap/cache/config.e2e.php');
  const configCacheEnv = path.join('bootstrap', 'cache', 'config.e2e.php');
  if (process.env.TURSO_DB_URL || process.env.DB_CONNECTION === 'libsql') {
    throw new Error('Refusing to run e2e: Turso variables are set. Unset them.');
  }
  if (fs.lstatSync(dbFile, { throwIfNoEntry: false })?.isSymbolicLink()) {
    throw new Error('Refusing to run e2e: database/e2e.sqlite must not be a symlink.');
  }
  fs.mkdirSync(path.dirname(dbFile), { recursive: true });
  fs.rmSync(dbFile, { force: true });
  fs.closeSync(fs.openSync(dbFile, 'wx'));
  if (fs.lstatSync(configCache, { throwIfNoEntry: false })?.isSymbolicLink()) {
    throw new Error('Refusing to run e2e: isolated config cache must not be a symlink.');
  }
  fs.rmSync(configCache, { force: true });
  fs.mkdirSync(path.dirname(configCache), { recursive: true });
  const env = {
    ...process.env,
    APP_ENV: 'testing',
    APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    APP_CONFIG_CACHE: configCacheEnv,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: dbFile,
    DATABASE_URL: '',
    TURSO_DB_URL: '',
    TURSO_DB_TOKEN: '',
    QF_CLIENT_ID: '',
    QF_CLIENT_SECRET: '',
    QURAN_API_CLIENT_ID: '',
    QURAN_API_CLIENT_SECRET: '',
    QURAN_API_AUTH_TOKEN: '',
    GOOGLE_CLIENT_ID: '',
    GOOGLE_CLIENT_SECRET: '',
  };
  const cwd = path.resolve(__dirname, '..');
  execFileSync('php', ['artisan', 'config:cache'], { cwd, env, stdio: 'inherit' });
  const expectedDb = JSON.stringify(dbFile);
  execFileSync('php', ['artisan', 'tinker', '--execute',
    `if (config('database.default') !== 'sqlite' || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== realpath(${expectedDb})) { throw new RuntimeException('E2E database identity check failed'); }`],
  { cwd, env, stdio: 'inherit' });
  execFileSync('php', ['artisan', 'migrate:fresh', '--seed', '--seeder=E2ESeeder', '--force'],
    { cwd, env, stdio: 'inherit' });
}
```

The database identity check must pass before `migrate:fresh`; otherwise setup stops without running the destructive command. The separate `APP_CONFIG_CACHE` prevents an existing developer config cache from overriding the test environment.

The Quran audio controller calls Quran.Foundation and falls back to `api.quran.com`; the Zakat page requests the nisab and currency APIs. With `APP_ENV=testing`, `AppServiceProvider` must install an HTTP fake for all URLs and call `Http::preventStrayRequests()`. The fake returns the offline/fallback responses, while stray requests fail. Keep the service credentials blank in the server environment as above. Exercise `/quran/surah/1` and `/zakat` in a feature test, inspect `Http::recorded()` for the expected request URLs, and verify the configured fake handles them; `preventStrayRequests()` ensures no real server-side request can escape.

`playwright.config.ts` (key parts):

```ts
import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';

const dbFile = path.resolve(__dirname, '../database/e2e.sqlite');

export default defineConfig({
  testDir: './tests',
  globalSetup: './global-setup.ts',
  fullyParallel: false,            // one SQLite file; keep serial until isolated per worker
  workers: 1,
  retries: process.env.CI ? 1 : 0,
  reporter: [['list'], ['html', { open: 'never' }]],
  expect: { toHaveScreenshot: { maxDiffPixelRatio: 0.01, animations: 'disabled' } },
  use: { baseURL: 'http://127.0.0.1:8080', trace: 'on-first-retry', screenshot: 'only-on-failure', locale: 'en-US', timezoneId: 'Asia/Dhaka' },
  webServer: {
    command: 'php artisan serve --host=127.0.0.1 --port=8080',
    cwd: '..',
    url: 'http://127.0.0.1:8080/health',
    reuseExistingServer: false,
    env: {
      APP_ENV: 'testing',
      APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
      APP_CONFIG_CACHE: path.join('bootstrap', 'cache', 'config.e2e.php'),
      DB_CONNECTION: 'sqlite',
      DB_DATABASE: dbFile,
      DATABASE_URL: '',
      TURSO_DB_URL: '',
      TURSO_DB_TOKEN: '',
      QF_CLIENT_ID: '',
      QF_CLIENT_SECRET: '',
      QURAN_API_CLIENT_ID: '',
      QURAN_API_CLIENT_SECRET: '',
      QURAN_API_AUTH_TOKEN: '',
      GOOGLE_CLIENT_ID: '',
      GOOGLE_CLIENT_SECRET: '',
      SESSION_DRIVER: 'file',
      CACHE_DRIVER: 'file',
    },
  },
  projects: [
    { name: 'setup', testMatch: /auth\.setup\.ts/ },
    { name: 'mobile',  use: { ...devices['Pixel 7'], storageState: '.auth/user.json' }, dependencies: ['setup'] },
    { name: 'tablet',  use: { viewport: { width: 768, height: 1024 }, storageState: '.auth/user.json' }, dependencies: ['setup'] },
    { name: 'desktop', use: { viewport: { width: 1440, height: 900 }, storageState: '.auth/user.json' }, dependencies: ['setup'] },
  ],
});
```

Note `php artisan serve` is for tests only. Locally the project rule says use `./start.sh`; the Playwright `webServer` passes its own env so the shell's `DB_CONNECTION` cannot leak in.

Login setup (`tests/auth.setup.ts`): the login form has labels "Email address" and "Password" (visually hidden) and a submit button.

```ts
import { test as setup, expect } from '@playwright/test';
setup('login', async ({ page }) => {
  await page.goto('/login');
  await page.getByLabel('Email address').fill('e2e@example.test');
  await page.getByLabel('Password').fill('e2e-password-123');
  await page.getByRole('button', { name: /sign in|log in/i }).click();
  await expect(page).toHaveURL(/dashboard/);
  await page.context().storageState({ path: '.auth/user.json' });
});
```

## Selectors: design for the refactor

The refactor will change every CSS class. **Never select by Tailwind classes.** Order of preference: role plus accessible name, label, text, then `data-testid`. Current markup has weak hooks: prayer buttons are found by inline `onclick="togglePrayer(...)"` attributes and have no test ids. In the first UI PR add stable hooks and keep them forever:

- `data-testid="prayer-card-fajr"`, `prayer-toggle-fajr` (and so on for each prayer)
- `data-testid="verse-text-<surah>-<verse>"` on Arabic text, `verse-translation-...`
- `data-testid="hadith-grade"`, `next-prayer`, `streak-count`, `points-total`

## Test catalogue

1. **Smoke** (every page loads, no console errors, no failed requests except known CDN-free local): `/`, `/login`, `/register`, then logged in `/dashboard`, `/prayers`, `/prayers/statistics`, `/quran`, `/quran/surah/1`, `/quran/reviews`, `/quran/statistics`, `/quran/search?q=mercy`, `/hadith`, `/zakat`, `/profile`, `/profile/edit`, `/leaderboard`. Known gap: `/leaderboard/user/{id}` renders a view that does not exist; record as a known failing test with `test.fixme` and a link to the issue until fixed.
2. **Prayers**: page shows five prayers; toggling Fajr changes state, persists after reload, and updates the dashboard count and points. Use `/prayers?date=2026-03-20` for deterministic **times**; logging always uses the server date, so assert state change, not specific dates.
3. **Quran**: surah 1 shows 7 verses; marking a verse read, understood, memorized persists; `arabic_text_size` and `quran_translation` preferences change the reader.
4. **Hadith**: browse and search work (seed a few rows in `E2ESeeder` from `TestHadithSeeder` data, which is sample data allowed in tests only); grade badge text present.
5. **Zakat**: enter amounts, result updates; nisab falls back offline (the external fetch fails soft).
6. **Profile**: change calculation method and madhab; prayer times page reflects it.
7. **Content integrity** (must stay green through the whole UI refactor):
   ```ts
   test('Al-Fatiha text is rendered exactly as stored', async ({ page }) => {
     await page.goto('/quran/surah/1');
     const texts = await page.locator('[data-testid^="verse-text-1-"]').allInnerTexts();
     expect(texts).toEqual(golden.alFatiha);   // golden/al-fatiha.json created from the DB seed, reviewed by the maintainer
   });
   ```
   Golden data is generated from the seeded database, not typed by an agent, and committed after maintainer review. Also assert `lang="ar"` and `dir="rtl"` on Arabic elements.
8. **Accessibility** (`@axe-core/playwright`): scan each page, fail on `serious` and `critical` violations; keep an allowlist file for pre-existing ones with issue links so the count only goes down.
   ```ts
   const results = await new AxeBuilder({ page }).withTags(['wcag2a','wcag2aa','wcag22aa']).analyze();
   expect(results.violations.filter(v => ['serious','critical'].includes(v.impact ?? ''))).toEqual([]);
   ```
9. **Visual regression**: `await expect(page).toHaveScreenshot('prayers.png', { fullPage: true, mask: [page.getByTestId('next-prayer'), page.getByTestId('clock')] })`. Mask anything time-dependent. Wait for fonts: `await page.evaluate(() => document.fonts.ready)`. The pages load Tailwind, Alpine and Font Awesome from CDNs: tests need network until the build pipeline replaces them; a failed CDN means unstyled screenshots, so the smoke test should assert that a known styled element has a non-default computed style.
10. **Keyboard**: tab through nav and prayer list; focus visible; Escape closes the user menu.

## Baseline workflow for the refactor

1. On the harness branch, before any UI change: `cd e2e && npm run test:update` to create baselines for mobile, tablet and desktop. Commit the generated per-spec directories (for example, `tests/visual.spec.ts-snapshots/`), not a manually created `__screenshots__` directory. Commit with the message `test(e2e): baseline before UI refactor`.
2. In each UI PR run `npm test`. Visual diffs on pages you intentionally changed are expected: review the diff images, then update only those baselines in a separate commit, naming the pages. Unexpected diffs elsewhere are regressions.
3. Content-integrity, smoke and a11y tests must be green with no baseline updates.
4. Platform note: screenshots differ between OSes. Generate and compare baselines in the same environment (use the CI job or the official Playwright Docker image), not between a laptop and CI.

## CI

`.github/workflows/ci.yml` contains an `e2e` job that activates automatically once `e2e/package.json` exists. It runs Playwright against the SQLite server and uploads the HTML report and traces on failure.

## Debugging flaky tests

1. Run with `--trace on --headed --workers=1`; open `npx playwright show-trace`.
2. Common causes here: CDN scripts not loaded yet (Alpine not initialized) so wait for `window.Alpine`; fonts not ready; `fetch` toggles racing the assertion (use `expect.poll` or wait for the response with `page.waitForResponse`); shared SQLite state between tests (reseed in `beforeAll` or use unique users); time-based UI.
3. Do not add arbitrary `waitForTimeout`. Wait for a condition.
4. Do not "fix" by loosening screenshot thresholds globally; mask the dynamic region.

## Playwright MCP (optional, exploratory only)

If your agent environment has the Playwright MCP server, use it to explore pages and draft selectors against the local e2e server. Anything it learns must be turned into committed spec files. Never point it at production, and never type real credentials.

## Prompts you can reuse

**Capture baseline**
> Set up the `e2e/` Playwright project per `.agents/skills/playwright-e2e/SKILL.md`: package.json, config with the safety guard, E2ESeeder, auth setup, smoke, content-integrity and visual specs for the routes listed in the skill. Add the `data-testid` hooks to the Blade views without changing styling or behavior. Run `npm run test:update`, then `npm test` twice to prove the baselines are stable. Do not touch Turso or any production setting.

**Write a flow test**
> Write a Playwright test for marking a verse as memorized in the Quran reader. Use role and test-id selectors only, no CSS classes. Assert persistence after reload and the change in the dashboard counters. Keep it independent of other tests.

**Triage a failing visual diff**
> The visual test for `/prayers` fails on desktop. Open the diff images, classify each region as intended change, dynamic content that needs masking, or regression, and propose the minimal fix. Do not update baselines unless I confirm the change is intended.
