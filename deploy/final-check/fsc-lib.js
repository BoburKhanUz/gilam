// Final System Check — shared helpers of fsc.js (A1) and a2.js (A2): FINAL_SYSTEM_CHECK.md §10.
const { execFileSync } = require('child_process');
const { createHmac, randomBytes } = require('crypto');
const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '../..');
// A PNG of the repository's own, as the expense's receipt (S7.3).
const RECEIPT = path.join(ROOT, 'mobile-app-customer/web/icons/Icon-512.png');

function loadRun(runDir) {
  const env = {};
  for (const line of fs.readFileSync(path.join(runDir, 'env'), 'utf8').trim().split('\n')) {
    const i = line.indexOf('=');
    env[line.slice(0, i)] = line.slice(i + 1);
  }
  const statePath = path.join(runDir, 'state.json');
  const state = fs.existsSync(statePath) ? JSON.parse(fs.readFileSync(statePath, 'utf8')) : {};
  const save = () => fs.writeFileSync(statePath, JSON.stringify(state, null, 1), { mode: 0o600 });
  return { env, state, save, runDir };
}

// ---------- database (the run's throwaway database only) ----------
function sql(run, query) {
  if (!/^carpet_platform_fsc_\d+$/.test(run.env.FSC_DB)) throw new Error('refusing database ' + run.env.FSC_DB);
  return execFileSync('docker', ['compose', '-f', `${ROOT}/docker-compose.yml`, 'exec', '-T', 'postgres',
    'psql', '-U', process.env.POSTGRES_USER || 'carpet_platform', '-d', run.env.FSC_DB, '-v', 'ON_ERROR_STOP=1', '-qAt', '-c', query], { encoding: 'utf8' }).trim();
}
const rows = (run, query) => JSON.parse(sql(run, `SELECT coalesce(json_agg(t), '[]'::json) FROM (${query}) t`));
const one = (run, query) => rows(run, query)[0] ?? null;

// ---------- direct API calls (cross-checks and refusals) ----------
async function api(run, method, p, { token, body, headers = {} } = {}) {
  const res = await fetch(run.env.FSC_API + p, {
    method,
    headers: { Accept: 'application/json', 'Accept-Language': 'uz', ...(body ? { 'Content-Type': 'application/json' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}), ...headers },
    body: body ? JSON.stringify(body) : undefined,
  });
  let json = null;
  try { json = await res.json(); } catch { /* not JSON */ }
  return { status: res.status, json };
}
/** A separate API session for checks: password, then (Super Admin) the TOTP challenge. */
async function apiLogin(run, login, password, totpSecret = null) {
  const r = await api(run, 'POST', '/auth/login', { body: { login, password, device_name: 'FSC check' } });
  if (r.status === 200) return r.json.data.token.access_token;
  if (r.status === 202 && totpSecret) {
    const { code } = await freshCode(run, totpSecret);
    const c = await api(run, 'POST', '/auth/two-factor/challenge', { body: { challenge: r.json.data.two_factor.challenge, code } });
    if (c.status === 200) return c.json.data.token.access_token;
    throw new Error(`two-factor challenge ${c.status} ${JSON.stringify(c.json)}`);
  }
  throw new Error(`login ${login}: ${r.status} ${JSON.stringify(r.json)?.slice(0, 300)}`);
}

// ---------- TOTP (RFC 6238, as frontend/e2e/helpers.ts) ----------
const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
function base32(text) {
  let bits = '';
  for (const ch of text.replace(/[\s=]/g, '').toUpperCase()) bits += B32.indexOf(ch).toString(2).padStart(5, '0');
  const bytes = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(bytes);
}
function totpAt(secret, step) {
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(step));
  const h = createHmac('sha1', base32(secret)).update(counter).digest();
  const o = h[19] & 0x0f;
  const bin = ((h[o] & 0x7f) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3];
  return String(bin % 1_000_000).padStart(6, '0');
}
/** Each step is accepted once: wait until a step later than the last used one is current (±1). */
async function freshCode(run, secret) {
  const now = () => Math.floor(Date.now() / 30_000);
  const step = Math.max(now(), (run.state.lastTotpStep ?? 0) + 1);
  while (step > now() + 1) await new Promise((ok) => setTimeout(ok, 1000));
  run.state.lastTotpStep = step;
  run.save();
  return { code: totpAt(secret, step), step };
}

// ---------- evidence ----------
const results = [];
let current = null;
function writeResults(run) {
  fs.writeFileSync(path.join(run.runDir, 'results.json'), JSON.stringify(results, null, 1));
}
/** One check: fn returns { ui, api, sql, note } (strings); a throw fails it and stops the run. */
async function step(run, pages, id, title, fn) {
  // Development only (FSC_SKIP=S1.2,S1.3): steps already done in this run. The evidence run skips nothing.
  if ((process.env.FSC_SKIP || '').split(',').includes(id)) { console.log(`${id} ${title} … skipped (FSC_SKIP)`); return {}; }
  const started = Date.now();
  current = { id, title };
  process.stdout.write(`${id} ${title} … `);
  try {
    const ev = (await fn()) || {};
    const shots = [];
    for (const [name, page] of Object.entries(pages)) {
      if (!page || page.isClosed()) continue;
      if (ev.shot === false || (ev.shot && !ev.shot.includes(name))) continue;
      const file = `${id}-${name}.png`;
      await page.screenshot({ path: path.join(run.runDir, 'shots', file) }).catch(() => {});
      shots.push(file);
    }
    if (process.env.FSC_DUMP) for (const [name, page] of Object.entries(pages)) if (page && !page.isClosed()) console.log(`\n--- ${id} ${name}\n` + (await page.locator('body').ariaSnapshot().catch(() => '')));
    // finding: the step showed a product problem the check reports (and works around as a user would).
    const result = ev.finding ? 'finding' : 'pass';
    results.push({ id, title, result, ms: Date.now() - started, ui: ev.ui ?? '', api: ev.api ?? '', sql: ev.sql ?? '', note: ev.note ?? '', finding: ev.finding ?? '', shots });
    writeResults(run);
    console.log(result === 'finding' ? `FINDING: ${ev.finding}` : 'pass');
    return ev;
  } catch (e) {
    const shots = [];
    for (const [name, page] of Object.entries(pages)) {
      if (!page || page.isClosed()) continue;
      const file = `${id}-${name}-FAILED.png`;
      await page.screenshot({ path: path.join(run.runDir, 'shots', file) }).catch(() => {});
      shots.push(file);
    }
    results.push({ id, title, result: 'fail', ms: Date.now() - started, error: String(e.stack || e).slice(0, 2000), shots });
    writeResults(run);
    console.log('FAIL\n' + String(e.stack || e).slice(0, 1500));
    throw e;
  }
}
function expectEq(what, actual, expected) {
  const a = JSON.stringify(actual), b = JSON.stringify(expected);
  if (a !== b) throw new Error(`${what}: expected ${b}, got ${a}`);
  return actual;
}
function expectTrue(what, value) {
  if (!value) throw new Error(`${what}: not true`);
  return value;
}

// ---------- browser ----------
// Playwright comes from NODE_PATH (a1.sh check), as for the web e2e; a2.js needs no browser.
async function launch() {
  const { chromium } = require('playwright');
  const proxy = process.env.HTTPS_PROXY || process.env.https_proxy;
  return chromium.launch({
    // The full Chromium (the apps draw with WebGL), or CHROMIUM_PATH.
    ...(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : { channel: 'chromium' }),
    args: proxy ? [`--proxy-server=${proxy}`, '--proxy-bypass-list=<local>;localhost;127.0.0.1;[::1]'] : [],
  });
}
/** The admin web's own dictionary (frontend/src/lib/i18n/<locale>.ts), compiled with its TypeScript. */
function adminDictionary(locale) {
  const ts = require(path.join(ROOT, 'frontend/node_modules/typescript'));
  const file = path.join(ROOT, 'frontend/src/lib/i18n', `${locale}.ts`);
  const js = ts.transpileModule(fs.readFileSync(file, 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } }).outputText;
  const mod = { exports: {} };
  // Only type imports, which compile away: anything else is refused.
  new Function('exports', 'module', 'require', js)(mod.exports, mod, (id) => { throw new Error(`${file} imports ${id}`); });
  return mod.exports.default;
}
/** Console errors, page errors and the client's own API responses of a page. */
function watch(run, page, label) {
  const log = { label, problems: [], errors: [], responses: [] };
  page.on('console', (m) => {
    if (m.type() !== 'error') return;
    const text = m.text();
    // A refused request is logged by the browser; the step that expects it checks the response itself.
    if (/the server responded with a status of 4\d\d/.test(text)) return;
    // Flutter logs an error and then its stack as two messages: keep them together.
    if (/^\s+at /.test(text) && log.errors.length) log.errors[log.errors.length - 1].stack += text + '\n';
    else log.errors.push({ text, stack: '', step: current?.id ?? null });
    log.problems.push(`${label}: ${text.slice(0, 300)}`);
  });
  // Which request failed (the console only says "Failed to load resource"); map tiles are blocked on purpose.
  page.on('requestfailed', (r) => {
    const url = r.url();
    const kind = /tile\.openstreetmap\.org/.test(url) ? 'tile' : /^https:\/\/fonts\.(gstatic|googleapis)\.com\//.test(url) ? 'font' : 'other';
    log.failedRequests = log.failedRequests || [];
    log.failedRequests.push({ kind, url: url.slice(0, 200), error: r.failure()?.errorText, step: current?.id ?? null });
  });
  page.on('pageerror', (e) => { log.errors.push({ text: 'pageerror: ' + e.message, stack: e.stack || '', step: current?.id ?? null }); log.problems.push(`${label} pageerror: ${e.message.slice(0, 300)}`); });
  page.on('response', async (r) => {
    const url = r.url();
    if (!url.startsWith(run.env.FSC_API)) return;
    const req = r.request();
    if (req.method() === 'OPTIONS') return;
    let body = null;
    try { body = await r.json(); } catch { /* not JSON */ }
    log.responses.push({ method: req.method(), path: url.slice(run.env.FSC_API.length), status: r.status(), body, at: Date.now(), step: current?.id ?? null });
  });
  return log;
}
/** The last response of the client to a request matching method + path regex. */
function lastResponse(log, method, re) {
  for (let i = log.responses.length - 1; i >= 0; i--) {
    const r = log.responses[i];
    if (r.method === method && re.test(r.path)) return r;
  }
  return null;
}
async function waitResponse(log, method, re, sinceMs, timeout = 20_000) {
  const until = Date.now() + timeout;
  while (Date.now() < until) {
    const r = log.responses.find((x) => x.at >= sinceMs && x.method === method && re.test(x.path));
    if (r) return r;
    await new Promise((ok) => setTimeout(ok, 200));
  }
  throw new Error(`no ${method} ${re} response within ${timeout} ms`);
}

// ---------- Flutter web (semantics) ----------
async function openFlutter(page, url, readyName) {
  for (let attempt = 1; ; attempt++) {
    await page.goto(url, { waitUntil: 'networkidle' });
    await page.waitForTimeout(4000);
    await page.evaluate(() => document.querySelector('flt-semantics-placeholder')?.click());
    try {
      await page.getByRole('button', { name: readyName }).first().waitFor({ timeout: 10_000 });
      return;
    } catch (e) {
      if (attempt >= 4) throw e;
    }
  }
}
const pause = (page, ms = 600) => page.waitForTimeout(ms);
/** Reopens the app (the session stays, as when a phone app is reopened) so screens load fresh data. */
async function reopenApp(page) {
  await page.reload({ waitUntil: 'networkidle' });
  await page.waitForTimeout(4000);
  await page.evaluate(() => document.querySelector('flt-semantics-placeholder')?.click());
  await page.waitForTimeout(1500);
}
/**
 * Flutter builds only what is on screen (lazy lists, scroll views): scroll with the wheel
 * until the element is there. dy > 0 scrolls down.
 */
async function scrollTo(page, loc, { steps = 25, dy = 320, x = null, y = null, both = true } = {}) {
  const vp = page.viewportSize();
  for (const dir of both ? [dy, -dy] : [dy]) {
    for (let i = 0; i <= steps; i++) {
      if ((await loc.count()) > 0 && (await loc.first().isVisible())) return loc.first();
      await page.mouse.move(x ?? vp.width / 2, y ?? vp.height * 0.55);
      await page.mouse.wheel(0, dir);
      await page.waitForTimeout(400);
    }
  }
  throw new Error(`not on screen after scrolling: ${loc}`);
}
async function tap(page, role, name, opts = {}) {
  const loc = page.getByRole(role, { name, exact: opts.exact ?? false });
  let target = opts.last ? loc.last() : loc.first();
  try {
    await target.waitFor({ timeout: opts.scroll ? 2500 : (opts.timeout ?? 15_000) });
  } catch (e) {
    if (!opts.scroll) throw e;
    target = await scrollTo(page, loc, { dy: opts.scroll === 'up' ? -320 : 320 });
    if (opts.last) target = loc.last();
  }
  await target.click();
  await pause(page, opts.wait ?? 700);
}
/** Types into a Flutter text field found by its label, replacing what is there. */
async function fill(page, label, text, opts = {}) {
  // The text field itself (role textbox), not another element that shares its label.
  const boxes = page.getByRole('textbox', { name: label, exact: opts.exact ?? false });
  const loc = (await boxes.count()) ? boxes.nth(opts.nth ?? 0)
    : (opts.exact ? page.getByLabel(label, { exact: true }) : page.getByLabel(label)).nth(opts.nth ?? 0);
  await loc.waitFor({ timeout: opts.timeout ?? 15_000 });
  const value = () => loc.evaluate((e) => e.value ?? '').catch(() => null);
  for (let attempt = 1; attempt <= 2; attempt++) {
    await loc.click();
    await pause(page, 300);
    // Clear only what is there: select-all + delete breaks typing into an empty multi-line field.
    const before = await value();
    if (before) {
      await page.keyboard.press('Control+A');
      await page.keyboard.press('Backspace');
    }
    await page.keyboard.type(String(text), { delay: 25 });
    await pause(page, 300);
    const after = await value();
    if (after === null || after.replace(/\s/g, '').includes(String(text).replace(/\s/g, ''))) return;
  }
  throw new Error(`"${label}" did not take "${text}"`);
}
/**
 * Text on screen: Flutter puts most of it in aria-labels (semantics), the admin web in text.
 * The apps group money digits with a no-break space (U+00A0): getByText normalizes it, an
 * attribute selector does not, so "74 400 soʻm" is also looked for as "74\u00a0400 soʻm".
 */
const textLocator = (page, text) => {
  const esc = (t) => t.replace(/\\/g, '\\\\').replace(/"/g, '\\"');
  const grouped = text.replace(/(\d) (?=\d)/g, '$1\u00a0');
  let loc = page.getByText(text, { exact: false }).or(page.locator(`[aria-label*="${esc(text)}"]`));
  if (grouped !== text) loc = loc.or(page.locator(`[aria-label*="${esc(grouped)}"]`));
  return loc;
};
/** Taps a button that opens a sheet or dialog and waits for something in it; taps again once if it did not open. */
async function openWith(page, role, name, expect, opts = {}) {
  for (let attempt = 1; attempt <= 3; attempt++) {
    await tap(page, role, name, { ...opts, wait: 1200 });
    try { await expect.first().waitFor({ timeout: 4000 }); return; } catch (e) { if (attempt === 3) throw e; }
  }
}
/** Waits for a text; if it is not there, scrolls down, then up (Flutter draws only what is on screen). */
async function seeText(page, text, timeout = 15_000) {
  const loc = textLocator(page, text);
  try {
    await loc.first().waitFor({ timeout: Math.min(timeout, 6000) });
    return text;
  } catch (e) {
    try { await scrollTo(page, loc, { steps: 12 }); return text; } catch { /* below */ }
    await loc.first().waitFor({ timeout: Math.max(1000, timeout - 6000) });
    return text;
  }
}
async function snapshot(page) {
  return page.locator('body').ariaSnapshot();
}
/**
 * Sorts a page's console errors. One kind is known and web-only: Flutter's focus traversal,
 * started by the web engine's view-focus events (DOM focusin/focusout; no such events on
 * Android), sorting a focus node whose render object is gone while a route is replaced.
 */
function classifyErrors(log, mapFile) {
  const fs = require('fs');
  let map = null;
  if (mapFile && fs.existsSync(mapFile)) {
    const { SourceMapConsumer } = require(path.join(ROOT, 'frontend/node_modules/source-map-js'));
    map = new SourceMapConsumer(JSON.parse(fs.readFileSync(mapFile, 'utf8')));
  }
  // repeat: release builds print only a summary for every error after the first one of a
  // session ("Another exception was thrown: Instance of 'minified:…'", a DiagnosticsProperty).
  // env: a resource the environment refused — map tiles the check blocks on purpose (Q12: no
  // tile provider yet), fallback web fonts through the sandbox proxy (phones use system fonts).
  // Chrome logs one "Failed to load resource" per failed request: at most that many per step.
  // markRead: finding C3 — opening a notification navigates away (context.go), the notification
  // list's provider is disposed while its mark-read request runs, and the request's continuation
  // calls ref.invalidate on the disposed ref (Riverpod throws; uncaught, nothing visible).
  const out = { webFocus: [], repeat: [], env: [], markRead: [], other: [] };
  const envBudget = {};
  for (const r of log.failedRequests || []) if (r.kind !== 'other') envBudget[r.step] = (envBudget[r.step] || 0) + 1;
  for (const e of log.errors) {
    if (e.text.startsWith('Another exception was thrown:')) { out.repeat.push({ step: e.step, text: e.text.slice(0, 200) }); continue; }
    if (/^Failed to load resource: net::/.test(e.text) && (envBudget[e.step] || 0) > 0) { envBudget[e.step]--; out.env.push({ step: e.step, text: e.text }); continue; }
    const frames = [];
    if (map) {
      for (const m of (e.text + '\n' + e.stack).matchAll(/main\.dart\.js:(\d+):(\d+)/g)) {
        const pos = map.originalPositionFor({ line: Number(m[1]), column: Number(m[2]) - 1 });
        frames.push(`${(pos.source || '?').replace(/^.*\/(packages|lib)\//, '$1/')}:${pos.line} ${pos.name || ''}`.trim());
      }
    }
    const entry = { step: e.step, text: e.text.slice(0, 200), frames: frames.slice(0, 8), raw: (e.text + '\n' + e.stack).slice(0, 1500) };
    if (frames.some((f) => f.includes('_ViewState.didChangeViewFocus'))) out.webFocus.push(entry);
    else if (frames.some((f) => f.includes('NotificationsController.markRead')) && frames.some((f) => f.includes('Ref._throwIfInvalidUsage'))) out.markRead.push(entry);
    else out.other.push(entry);
  }
  out.failedRequests = log.failedRequests || [];
  return out;
}
const randomPassword = (prefix) => `${prefix}${randomBytes(6).toString('hex')}Aa1`;

module.exports = {
  ROOT, RECEIPT, adminDictionary, loadRun, sql, rows, one, api, apiLogin, totpAt, freshCode, results, step, expectEq, expectTrue,
  launch, watch, classifyErrors, lastResponse, waitResponse, openFlutter, reopenApp, pause, scrollTo, tap, openWith, fill, seeText, textLocator, snapshot, randomPassword, writeResults,
};
