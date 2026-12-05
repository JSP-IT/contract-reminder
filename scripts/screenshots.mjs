// Captures the README screenshots from running instances with demo data (see the README, "Screenshots").
//   npm install --no-save playwright-core
//   node scripts/screenshots.mjs <english base URL> [finnish base URL]
// The demo data is written in the language of APP_LOCALE, so the English and Finnish screenshots come from
// separate instances. Uses the locally installed Microsoft Edge (set BROWSER_CHANNEL=chrome for Google Chrome).
import { chromium } from 'playwright-core';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';

const [enBase = 'http://localhost:8080', fiBase] = process.argv.slice(2);
const out = fileURLToPath(new URL('../docs/screenshots/', import.meta.url));
await mkdir(out, { recursive: true });

// English browser UI, so that date fields use the English format in the English screenshots.
const browser = await chromium.launch({ channel: process.env.BROWSER_CHANNEL ?? 'msedge', args: ['--lang=en-GB'] });
const problems = [];

async function session(base, language) {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: language === 'fi' ? 'fi-FI' : 'en-GB' });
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

const en = await session(enBase, 'en');
await shot(en, '/', 'dashboard.png', { fullPage: true });
await shot(en, '/contracts', 'contracts.png');
const lease = await en.page.locator('table a[href*="/contracts/"]', { hasText: 'Office lease' }).first().getAttribute('href');
await shot(en, new URL(lease).pathname, 'contract.png', { fullPage: true });
await shot(en, '/deadlines?range=90', 'deadlines.png');
await shot(en, '/calendar', 'calendar.png', { fullPage: true });
await shot(en, '/contracts/create', 'contract-form.png', { fullPage: true });
await shot(en, '/admin/settings', 'settings.png', { fullPage: true });

if (fiBase) {
  const fi = await session(fiBase, 'fi');
  await shot(fi, '/', 'dashboard-fi.png', { fullPage: true });
  await shot(fi, '/calendar', 'calendar-fi.png', { fullPage: true });
}

await browser.close();
if (problems.length) {
  console.error(problems.join('\n'));
  process.exitCode = 1;
}
