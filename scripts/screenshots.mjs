// Captures the README screenshots from running instances with demo data (see the README, "Screenshots").
//   npm install --no-save playwright-core
//   node scripts/screenshots.mjs <english base URL> [finnish base URL]
// The demo data is written in the language of APP_LOCALE, so the English and Finnish screenshots come from
// separate instances, seeded the same day so that they show the same contracts and dates. Run
// "php artisan reminders:send" once in each instance before "php artisan db:seed" (SEED_DEMO_DATA=false), so that
// the dashboard does not warn about the reminder task and no extra reminders are sent. With a Finnish URL the
// script also saves a Finnish version of every English screenshot in docs/screenshots/fi/ with the same file name
// (same views, sizes and themes), next to the Finnish README images dashboard-fi.png and calendar-fi.png.
// Uses the locally installed Microsoft Edge (set BROWSER_CHANNEL=chrome for Google Chrome).
import { chromium } from 'playwright-core';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';

const [enBase = 'http://localhost:8080', fiBase] = process.argv.slice(2);
const out = fileURLToPath(new URL('../docs/screenshots/', import.meta.url));
await mkdir(`${out}fi/`, { recursive: true });

// The browser UI language decides the format of the date fields, so each language has its own browser.
const browsers = {};
const browserFor = async (language) => (browsers[language] ??= await chromium.launch({
  channel: process.env.BROWSER_CHANNEL ?? 'msedge', args: [language === 'fi' ? '--lang=fi-FI' : '--lang=en-GB'],
}));
const problems = [];

async function session(base, language, colorScheme = 'light') {
  const browser = await browserFor(language);
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: language === 'fi' ? 'fi-FI' : 'en-GB', colorScheme });
  const page = await context.newPage();
  page.on('console', (m) => { if (m.type() === 'error' || m.type() === 'warning') problems.push(`[${language}] console ${m.type()}: ${m.text()}`); });
  page.on('pageerror', (e) => problems.push(`[${language}] page error: ${e.message}`));
  page.on('response', (r) => { if (r.status() >= 400) problems.push(`[${language}] HTTP ${r.status()} ${r.url()}`); });
  await page.goto(`${base}/login`);
  await page.fill('#f-email', 'admin@example.com');
  await page.fill('#f-password', 'demo-password');
  await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.click('form[action$="/login"] button[type=submit]')]);
  // The signed-in user's language decides the page language.
  await Promise.all([page.waitForLoadState('load'), page.click(`form[action$="/locale/${language}"] button`)]);
  return { context, page, base };
}

async function shot({ page, base }, path, name, options = {}) {
  await page.goto(`${base}${path}`);
  await page.waitForLoadState('networkidle');
  if (options.before) await options.before(page);
  await page.screenshot({ path: `${out}${name}`, fullPage: options.fullPage ?? false });
  console.log('saved', name);
}

// The README screenshots of one instance: English in docs/screenshots/, Finnish in docs/screenshots/fi/.
async function readmeShots(base, language) {
  const dir = language === 'fi' ? 'fi/' : '';
  const s = await session(base, language);
  await shot(s, '/', `${dir}dashboard.png`, { fullPage: true });
  await shot(s, '/contracts', `${dir}contracts.png`);
  const title = language === 'fi' ? 'Toimitilan vuokrasopimus' : 'Office lease';
  const lease = new URL(await s.page.locator('table a[href*="/contracts/"]', { hasText: title }).first().getAttribute('href')).pathname;
  await shot(s, lease, `${dir}contract.png`, { fullPage: true });
  await shot(s, '/deadlines?range=90', `${dir}deadlines.png`);
  await shot(s, '/calendar', `${dir}calendar.png`, { fullPage: true });
  await shot(s, '/contracts/create', `${dir}contract-form.png`, { fullPage: true });
  await shot(s, '/admin/settings', `${dir}settings.png`, { fullPage: true });
  if (language === 'fi') {
    await shot(s, '/', 'dashboard-fi.png', { fullPage: true });
    await shot(s, '/calendar', 'calendar-fi.png', { fullPage: true });
  }
  const dark = await session(base, language, 'dark');
  await shot(dark, lease, `${dir}contract-dark.png`, { fullPage: true });
  await shot(dark, '/contracts/create', `${dir}contract-form-dark.png`, { fullPage: true });
}

await readmeShots(enBase, 'en');
if (fiBase) await readmeShots(fiBase, 'fi');

for (const browser of Object.values(browsers)) await browser.close();
if (problems.length) {
  console.error(problems.join('\n'));
  process.exitCode = 1;
}
