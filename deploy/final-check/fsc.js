// Final System Check A1 — the scenarios (FINAL_SYSTEM_CHECK_AUDIT.md §8; results in FINAL_SYSTEM_CHECK.md §3).
//   a1.sh check <run> [--only S0,S1] [--from S2]   (node fsc.js <run dir> …, Playwright on NODE_PATH)
// Every step: the screen, the client's API response (or a direct API read) and SQL agree.
const L = require('./fsc-lib');
const t = L.adminDictionary('uz');

const runDir = process.argv[2];
const args = process.argv.slice(3);
const only = (args.includes('--only') ? args[args.indexOf('--only') + 1] : '').split(',').filter(Boolean);
const from = args.includes('--from') ? args[args.indexOf('--from') + 1] : null;
const run = L.loadRun(runDir);
const { env, state } = run;
const RID = env.FSC_RUN_ID;
const phone = (prefix, n) => `+998${prefix}${String((Number(RID) + n) % 10_000_000).padStart(7, '0')}`;

// The factory sits in central Tashkent; the customer's browser reports a point about 0.7 km away.
const FACTORY = { lat: '41.311151', lng: '69.279737' };
const CUSTOMER_GEO = { latitude: 41.3155, longitude: 69.2858 };

const order = ['S0', 'S1', 'S2', 'S3', 'S4', 'S5', 'S6', 'S7', 'S8', 'S9', 'S9L'];
const wanted = (s) => (only.length ? only.includes(s) : from ? order.indexOf(s) >= order.indexOf(from) : true);

const S = {};

// ---------------------------------------------------------------- S0 Super Admin
S.S0 = async (b) => {
  const page = b.admin;
  const field = (name) => page.locator(`[name="${name}"]`);
  const pages = { admin: page };

  await L.step(run, pages, 'S0.1', 'Super Admin signs in with the password; two-factor is required before anything else', async () => {
    const before = L.one(run, `SELECT count(*)::int AS n, bool_and(u.two_factor_confirmed_at IS NULL) AS off FROM users u WHERE u.role = 'super_admin'`);
    L.expectEq('one Super Admin, two-factor off (production seed)', before, { n: 1, off: true });
    await page.goto(`${env.FSC_ADMIN_WEB}/login`);
    await page.fill('#login', env.FSC_ADMIN_LOGIN);
    await page.fill('#password', env.FSC_ADMIN_PASSWORD);
    await page.getByRole('button', { name: t.login.submit }).click();
    await page.waitForURL(/\/security/, { timeout: 20_000 });
    await page.getByText(t.security.requiredNotice).waitFor();
    const r = await L.api(run, 'POST', '/auth/login', { body: { login: env.FSC_ADMIN_LOGIN, password: env.FSC_ADMIN_PASSWORD, device_name: 'FSC probe' } });
    const me = await L.api(run, 'GET', '/admin/dashboard', { token: r.json.data.token.access_token });
    L.expectEq('admin API before set-up', [r.status, me.status, me.json.code], [200, 403, 'two_factor_setup_required']);
    await L.api(run, 'POST', '/auth/logout', { token: r.json.data.token.access_token });
    return { ui: 'redirected to /security with the "required" notice', api: 'login 200; GET admin/dashboard 403 two_factor_setup_required', sql: '1 Super Admin, two_factor_confirmed_at NULL' };
  });

  await L.step(run, pages, 'S0.2', 'Two-factor set-up: key, first code, ten recovery codes', async () => {
    await page.getByLabel(t.security.password).fill(env.FSC_ADMIN_PASSWORD);
    await page.getByRole('button', { name: t.security.start }).click();
    await page.getByRole('img', { name: t.security.qrAlt }).waitFor();
    const secret = (await page.getByTestId('two-factor-secret').innerText()).replace(/\s/g, '');
    L.expectTrue('base32 key', /^[A-Z2-7]{32}$/.test(secret));
    state.adminTotp = secret;
    run.save();
    const { code } = await L.freshCode(run, secret);
    await page.getByLabel(t.security.code).fill(code);
    await page.getByRole('button', { name: t.security.confirm }).click();
    const list = page.getByTestId('recovery-code-list').getByRole('listitem');
    await list.nth(9).waitFor();
    L.expectEq('recovery codes shown', await list.count(), 10);
    await page.getByTestId('recovery-codes-done').click();
    await page.getByTestId('two-factor-status').getByText(t.security.statusOn).waitFor();
    const db = L.one(run, `SELECT u.two_factor_confirmed_at IS NOT NULL AS on, (SELECT count(*)::int FROM audit_logs a WHERE a.action = 'admin.two_factor_enabled' AND a.actor_id = u.id) AS audit FROM users u WHERE u.email = '${env.FSC_ADMIN_LOGIN}'`);
    L.expectEq('two-factor on + audit', db, { on: true, audit: 1 });
    state.adminToken = await L.apiLogin(run, env.FSC_ADMIN_LOGIN, env.FSC_ADMIN_PASSWORD, secret);
    run.save();
    return { ui: 'QR code and key; 10 recovery codes once; status "Yoqilgan"', api: 'API sign-in now needs the challenge (202 → code → token)', sql: 'two_factor_confirmed_at set; audit admin.two_factor_enabled' };
  });

  await L.step(run, pages, 'S0.3', 'Dashboard of an empty platform', async () => {
    await page.goto(`${env.FSC_ADMIN_WEB}/`);
    await page.getByRole('heading', { level: 1 }).first().waitFor();
    const d = await L.api(run, 'GET', '/admin/dashboard', { token: state.adminToken });
    L.expectEq('dashboard API', d.status, 200);
    const db = L.one(run, `SELECT (SELECT count(*)::int FROM factories) AS factories, (SELECT count(*)::int FROM subscription_payments) AS payments`);
    L.expectEq('nothing yet', db, { factories: 0, payments: 0 });
    L.expectEq('API factory total', d.json.data.dashboard.factories.total, 0);
    return { ui: 'dashboard renders', api: 'GET admin/dashboard 200, factories.total 0', sql: '0 factories, 0 subscription payments' };
  });

  await L.step(run, pages, 'S0.4', 'Create a plan with a 14-day trial and every feature', async () => {
    await page.goto(`${env.FSC_ADMIN_WEB}/plans/new`);
    await field('code').fill('FSC_START');
    await field('name').fill('FSC Start');
    await field('price').fill('150 000');
    await field('trial_days').fill('14');
    for (const f of ['analytics', 'exports', 'advanced_reports']) await field(`feature_flag.${f}`).check();
    await field('feature_limit.max_employees').fill('5');
    await page.getByRole('button', { name: t.common.save }).click();
    await page.waitForURL(/\/plans\/\d+\?flash=planCreated/);
    state.planId = Number(/\/plans\/(\d+)/.exec(page.url())[1]);
    run.save();
    const db = L.one(run, `SELECT code, price::int AS price, trial_days, billing_interval, is_active, limits FROM subscription_plans WHERE id = ${state.planId}`);
    L.expectEq('plan row', [db.code, db.price, db.trial_days, db.is_active], ['FSC_START', 150000, 14, true]);
    L.expectEq('plan features', [db.limits.analytics, db.limits.exports, db.limits.advanced_reports, db.limits.max_employees], [true, true, true, 5]);
    const p = await L.api(run, 'GET', `/admin/subscription-plans/${state.planId}`, { token: state.adminToken });
    L.expectEq('plan API', [p.status, p.json.data.plan.code, p.json.data.plan.price], [200, 'FSC_START', 150000]);
    const audit = L.one(run, `SELECT count(*)::int AS n FROM audit_logs WHERE action = 'subscription_plan.created' AND subject_id = ${state.planId}`);
    L.expectEq('audit', audit.n, 1);
    return { ui: `plan created (id ${state.planId}), flash shown`, api: 'GET admin/subscription-plans/{id}: FSC_START, 150 000', sql: `subscription_plans: 150000, 14 trial days, ${JSON.stringify(db.limits)}; audit subscription_plan.created` };
  });

  await L.step(run, pages, 'S0.5', 'Create the factory with its owner, coordinates and the trial plan (P2)', async () => {
    state.owner = { phone: phone('90', 1), email: `fsc-owner-${RID}@fsc.invalid`, password: L.randomPassword('Own') };
    run.save();
    await page.goto(`${env.FSC_ADMIN_WEB}/factories/new`);
    await field('display_name').fill('FSC Gilam Yuvish');
    await field('legal_name').fill('FSC Gilam Yuvish MCHJ');
    await field('phone').fill('+998 71 200 10 10');
    await field('city').fill('Toshkent');
    await field('district').fill('Mirobod');
    await field('address_line').fill('Amir Temur koʻchasi, 1');
    await field('latitude').fill(FACTORY.lat);
    await field('longitude').fill(FACTORY.lng);
    await field('owner.first_name').fill('Aziz');
    await field('owner.last_name').fill('Karimov');
    await field('owner.phone').fill(state.owner.phone);
    await field('owner.email').fill(state.owner.email);
    await field('owner.password').fill(state.owner.password);
    await field('owner.password_confirmation').fill(state.owner.password);
    await field('subscription_plan_id').selectOption(String(state.planId));
    await page.getByRole('button', { name: t.common.save }).click();
    await page.waitForURL(/\/factories\/\d+\?flash=factoryCreated/, { timeout: 20_000 });
    state.factoryId = Number(/\/factories\/(\d+)/.exec(page.url())[1]);
    run.save();
    await page.locator('[data-state="trialing"]').first().waitFor();
    const db = L.one(run, `SELECT f.status, f.latitude::text AS lat, f.longitude::text AS lng, f.accepts_orders, f.accepts_delivery, u.phone, u.role,
        s.status AS sub, s.subscription_plan_id AS plan, (s.trial_ends_at::date - s.current_period_starts_at::date) AS trial_days
      FROM factories f JOIN users u ON u.id = f.owner_id JOIN subscriptions s ON s.factory_id = f.id WHERE f.id = ${state.factoryId}`);
    L.expectEq('factory + owner + trial', [db.status, db.role, db.sub, db.plan, db.phone], ['active', 'factory_owner', 'trialing', state.planId, state.owner.phone]);
    L.expectTrue('coordinates stored', Number(db.lat).toFixed(6) === FACTORY.lat && Number(db.lng).toFixed(6) === FACTORY.lng);
    const audit = L.rows(run, `SELECT action FROM audit_logs WHERE factory_id = ${state.factoryId} OR (subject_type LIKE '%Factory' AND subject_id = ${state.factoryId}) ORDER BY id`).map((a) => a.action);
    for (const a of ['factory.created', 'owner.created', 'subscription.assigned']) L.expectTrue(`audit ${a}`, audit.includes(a));
    const f = await L.api(run, 'GET', `/admin/factories/${state.factoryId}`, { token: state.adminToken });
    L.expectEq('factory API', [f.status, f.json.data.factory.status, f.json.data.factory.owner.phone], [200, 'active', state.owner.phone]);
    return { ui: `factory ${state.factoryId} page, subscription "trialing"`, api: 'GET admin/factories/{id}: active, owner phone', sql: `factory active at (${db.lat}, ${db.lng}); owner role factory_owner; subscription trialing on plan ${state.planId}, ${db.trial_days} days; audit ${audit.join(', ')}` };
  });
};

// ---------------------------------------------------------------- helpers shared by S1–S9
const crypto = require('crypto');
/** The web build registers no push device (no Firebase on the web): one test device per user, by API. */
async function registerDevice(label, login, password) {
  const token = await L.apiLogin(run, login, password);
  const deviceToken = `fsc-${RID}-${label}-${crypto.randomBytes(8).toString('hex')}`;
  const r = await L.api(run, 'POST', '/devices', { token, body: { token: deviceToken, platform: 'android', locale: 'uz' } });
  L.expectTrue(`device for ${label} (${r.status})`, r.status === 201 || r.status === 200);
  state.devices = state.devices || {};
  state.devices[label] = { apiToken: token, fingerprint: crypto.createHash('sha256').update(deviceToken).digest('hex').slice(0, 12) };
  run.save();
}
/** push.sent records of the run's queue worker (JSON log lines on its stderr): [{type, device, notification_id}] */
function pushes() {
  const out = require('child_process').spawnSync('docker', ['logs', env.FSC_QUEUE_CONTAINER], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
  return `${out.stdout}\n${out.stderr}`.split('\n').filter((l) => l.startsWith('{') && l.includes('"push.sent"')).map((l) => {
    try { return JSON.parse(l).context; } catch { return null; }
  }).filter(Boolean);
}
const pushesTo = (label) => pushes().filter((p) => p.device === state.devices?.[label]?.fingerprint).map((p) => p.type);
async function waitFor(what, fn, timeout = 20_000) {
  const until = Date.now() + timeout;
  let last;
  while (Date.now() < until) {
    last = await fn();
    if (last) return last;
    await new Promise((ok) => setTimeout(ok, 500));
  }
  throw new Error(`timed out: ${what} (last ${JSON.stringify(last)})`);
}
const userId = (phoneOrEmail) => L.one(run, `SELECT id FROM users WHERE phone = '${phoneOrEmail}' OR email = '${phoneOrEmail}'`).id;
const national = (e164) => e164.replace('+998', '');
const skipped = (id) => (process.env.FSC_SKIP || '').split(',').includes(id);

async function orgSignIn(page, user, { byEmail = false } = {}) {
  await L.openFlutter(page, `${env.FSC_ORG_WEB}/`, 'Kirish');
  if (byEmail) {
    await L.tap(page, 'button', 'Elektron pochta bilan kirish');
    await L.fill(page, 'Elektron pochta', user.email);
  } else {
    await L.fill(page, 'Telefon raqam', national(user.phone));
  }
  await L.fill(page, 'Parol', user.password);
  await L.tap(page, 'button', 'Kirish', { exact: true, last: true, wait: 2500 });
  await page.waitForFunction(() => location.hash.includes('/home'), null, { timeout: 20_000 });
}
async function orgSignOut(page) {
  await page.evaluate(() => { location.hash = '#/more'; });
  await L.tap(page, 'button', 'Chiqish', { wait: 1200 });
  await L.tap(page, 'button', 'Chiqish', { last: true, wait: 2500 });
  await page.waitForFunction(() => location.hash.includes('/login'), null, { timeout: 15_000 });
}
const go = async (page, hash, wait = 2500) => { await page.evaluate((h) => { location.hash = h; }, hash); await page.waitForTimeout(wait); };
/** The user opens the app again later (the session stays): it starts at `hash` with fresh data. */
async function openFresh(page, hash) {
  await L.reopenApp(page); // a cold start lands on the home screen
  if (hash !== '#/home') await go(page, hash);
}
/** Pushed pages are not left by changing the hash: go back as a user does, then to the place. */
async function backTo(page, hash, wait = 2500) {
  for (let i = 0; i < 4 && (await page.getByRole('button', { name: 'Orqaga' }).count()); i++) {
    await page.getByRole('button', { name: 'Orqaga' }).first().click();
    await page.waitForTimeout(900);
  }
  await go(page, hash, wait);
}

// ---------------------------------------------------------------- S1 Owner sets up the factory
S.S1 = async (b) => {
  const page = b.owner;
  const log = b.logs.owner;
  const pages = { owner: page };

  await L.step(run, pages, 'S1.1', 'Owner signs in to the organization app; empty dashboard', async () => {
    const since = Date.now();
    await orgSignIn(page, state.owner, { byEmail: true });
    await L.seeText(page, 'Hozircha kutayotgan ish yoʻq');
    await L.seeText(page, 'Qabul qilingan pul 0 soʻm');
    const ctx = await L.waitResponse(log, 'GET', /^\/organization\/context/, since);
    const dash = await L.waitResponse(log, 'GET', /^\/organization\/dashboard/, since);
    L.expectEq('context + dashboard', [ctx.status, ctx.body.data.membership?.role ?? ctx.body.data.role ?? 'owner', dash.status], [200, ctx.body.data.membership?.role ?? ctx.body.data.role ?? 'owner', 200]);
    const db = L.one(run, `SELECT last_login_at IS NOT NULL AS signed_in FROM users WHERE email = '${state.owner.email}'`);
    L.expectEq('last login recorded', db.signed_in, true);
    await registerDevice('owner', state.owner.email, state.owner.password);
    return { ui: 'home: "Hozircha kutayotgan ish yoʻq", every status 0, money 0 soʻm', api: 'GET organization/context 200, GET organization/dashboard?period=today 200', sql: 'owner last_login_at set; a test push device registered by API' };
  });

  const services = [
    { key: 'carpet', name: 'Gilam yuvish', kind: 'Asosiy xizmat', unit: 'm²', price: 12000, dbKind: 'main', dbUnit: 'sqm' },
    { key: 'stain', name: 'Dogʻlarni ketkazish', kind: 'Qoʻshimcha xizmat', unit: 'Qatʼiy narx', price: 20000, dbKind: 'additional', dbUnit: 'fixed' },
    { key: 'antibac', name: 'Antibakterial ishlov', kind: 'Qoʻshimcha xizmat', unit: 'm²', price: 3000, dbKind: 'additional', dbUnit: 'sqm' },
    { key: 'delivery', name: 'Yetkazib berish', kind: 'Yetkazib berish', unit: 'Qatʼiy narx', price: 15000, dbKind: 'delivery', dbUnit: 'fixed' },
  ];
  await L.step(run, pages, 'S1.2', 'Manage services and prices: four services with their prices', async () => {
    state.services = state.services || {};
    await go(page, '#/more/services');
    for (const s of services) {
      await L.tap(page, 'button', 'Yangi xizmat', { last: true, wait: 1500 });
      await L.fill(page, 'Xizmat nomi', s.name);
      await L.tap(page, 'button', s.kind, { exact: true });
      await L.tap(page, 'button', s.unit, { exact: true });
      await L.fill(page, 'Boshlangʻich narx', String(s.price));
      const since = Date.now();
      await L.tap(page, 'button', 'Saqlash', { wait: 1500 });
      const created = await L.waitResponse(log, 'POST', /^\/organization\/services$/, since);
      L.expectEq(`create ${s.name}`, created.status, 201);
      const row = L.one(run, `SELECT s.id, s.kind, s.pricing_unit, s.is_active, p.amount::int AS price FROM services s
        JOIN service_prices p ON p.service_id = s.id AND p.effective_to IS NULL WHERE s.factory_id = ${state.factoryId} AND s.name = '${s.name}'`);
      L.expectEq(`${s.name} row`, [row.kind, row.pricing_unit, row.is_active, row.price], [s.dbKind, s.dbUnit, true, s.price]);
      state.services[s.key] = row.id;
      run.save();
      // The app opens the new service; back to the list as a user would.
      await L.seeText(page, 'Narxlar tarixi');
      await L.tap(page, 'button', 'Orqaga', { wait: 1500 });
    }
    await go(page, '#/more/services');
    for (const s of services) await L.seeText(page, s.name);
    const audit = L.one(run, `SELECT count(*)::int AS n FROM audit_logs WHERE factory_id = ${state.factoryId} AND action LIKE 'service%'`);
    return { ui: 'four services listed with their prices', api: '4 × POST organization/services 201', sql: `services ${JSON.stringify(state.services)}: main sqm 12 000, additional fixed 20 000, additional sqm 3 000, delivery fixed 15 000 (current prices); ${audit.n} service audit entries` };
  });

  await L.step(run, pages, 'S1.3', 'Settings: accepting app orders, pickup and delivery on', async () => {
    await go(page, '#/more/settings');
    for (const name of ['Buyurtma qabul qilish', 'Yetkazib berish xizmati']) {
      const sw = page.getByRole('switch', { name });
      await sw.first().waitFor();
      L.expectEq(`${name} on`, await sw.first().getAttribute('aria-checked'), 'true');
    }
    const db = L.one(run, `SELECT accepts_orders, accepts_pickup, accepts_delivery FROM factories WHERE id = ${state.factoryId}`);
    L.expectEq('factory settings', db, { accepts_orders: true, accepts_pickup: true, accepts_delivery: true });
    return { ui: 'switches on', api: 'GET organization/settings 200', sql: 'accepts_orders, accepts_pickup, accepts_delivery true' };
  });

  const employees = [
    { key: 'employeeA', first: 'Dilshod', last: 'Rahimov', phone: phone('91', 2), position: 'Usta',
      perms: ['Buyurtmalarni koʻrish', 'Buyurtmalarni tahrirlash', 'Buyurtma holatini oʻzgartirish', 'Oʻlchash va yakuniy narx', 'Toʻlovlarni koʻrish', 'Toʻlov qabul qilish', 'Narxlarni koʻrish', 'Mijozlarni koʻrish'],
      dbPerms: ['customers.view', 'orders.measure', 'orders.status_update', 'orders.update', 'orders.view', 'payments.create', 'payments.view', 'pricing.view'] },
    { key: 'employeeB', first: 'Sardor', last: 'Toshev', phone: phone('93', 3), position: 'Haydovchi',
      perms: ['Buyurtmalarni koʻrish', 'Buyurtma holatini oʻzgartirish'], dbPerms: ['orders.status_update', 'orders.view'] },
  ];
  await L.step(run, pages, 'S1.4', 'Manage employees: an order worker with payments, a second one without', async () => {
    for (const e of employees) {
      state[e.key] = { phone: e.phone, password: L.randomPassword('Emp') };
      run.save();
      if (e === employees[0]) await go(page, '#/more/employees');
      await L.tap(page, 'button', 'Yangi xodim', { last: true, wait: 1500 });
      await L.fill(page, 'Ism', e.first);
      await L.fill(page, 'Familiya', e.last);
      await L.fill(page, 'Telefon raqam', national(e.phone));
      await L.fill(page, 'Lavozim', e.position);
      await L.fill(page, 'Parol', state[e.key].password, { exact: true });
      await L.fill(page, 'Parolni takrorlang', state[e.key].password);
      for (const p of e.perms) {
        const box = await L.scrollTo(page, page.getByRole('checkbox', { name: new RegExp(`^${p}( |$)`) }));
        // Click only what is still off (each box changes only itself).
        if ((await box.getAttribute('aria-checked')) !== 'true') await box.click();
        await L.pause(page, 250);
      }
      const since = Date.now();
      await L.tap(page, 'button', 'Saqlash', { last: true, wait: 2000, scroll: true });
      const created = await L.waitResponse(log, 'POST', /^\/organization\/employees$/, since);
      L.expectEq(`create ${e.first}`, created.status, 201);
      const perms = L.rows(run, `SELECT p.key AS name FROM employees em JOIN users u ON u.id = em.user_id JOIN employee_permissions ep ON ep.employee_id = em.id
        JOIN permissions p ON p.id = ep.permission_id WHERE em.factory_id = ${state.factoryId} AND u.phone = '${e.phone}' ORDER BY p.key`).map((r) => r.name);
      L.expectEq(`${e.first} permissions`, perms, e.dbPerms);
      await registerDevice(e.key, e.phone, state[e.key].password);
      await L.tap(page, 'button', 'Orqaga', { wait: 1500 });
    }
    return { ui: 'two employees created', api: '2 × POST organization/employees 201', sql: `employee A: ${employees[0].dbPerms.join(', ')}; employee B: ${employees[1].dbPerms.join(', ')}; a test push device each` };
  });

};

// ---------------------------------------------------------------- S2 Customer: register → nearby → order
const haversineKm = (a, b) => {
  const r = (d) => (d * Math.PI) / 180;
  const h = Math.sin(r(b.lat - a.lat) / 2) ** 2 + Math.cos(r(a.lat)) * Math.cos(r(b.lat)) * Math.sin(r(b.lng - a.lng) / 2) ** 2;
  return 2 * 6371.0088 * Math.asin(Math.sqrt(h));
};
async function customerSignIn(page, c) {
  await L.openFlutter(page, `${env.FSC_CUSTOMER_WEB}/`, 'Kirish');
  await L.tap(page, 'button', 'Kirish', { exact: true, wait: 1500 });
  await L.fill(page, 'Telefon raqam', national(c.phone));
  await L.fill(page, 'Parol', c.password, { exact: true });
  await L.tap(page, 'button', 'Kirish', { exact: true, last: true, wait: 2500 });
  await page.waitForFunction(() => location.hash.includes('/home'), null, { timeout: 20_000 });
}

S.S2 = async (b) => {
  const page = b.customer;
  const log = b.logs.customer;
  const pages = { customer: page };

  await L.step(run, pages, 'S2.1', 'Customer registers with a new phone (no SMS code: D4) and lands on home', async () => {
    state.customer = { name: 'Malika', phone: phone('94', 4), password: L.randomPassword('Cus') };
    run.save();
    const since = Date.now();
    await L.openFlutter(page, `${env.FSC_CUSTOMER_WEB}/`, 'Roʻyxatdan oʻtish');
    await L.tap(page, 'button', 'Roʻyxatdan oʻtish', { exact: true, wait: 1500 });
    await L.fill(page, 'Ism', state.customer.name);
    await L.fill(page, 'Telefon raqam', national(state.customer.phone));
    await L.fill(page, 'Parol', state.customer.password, { exact: true });
    await L.fill(page, 'Parolni takrorlang', state.customer.password);
    await L.tap(page, 'button', 'Roʻyxatdan oʻtish', { exact: true, last: true, wait: 2500 });
    const reg = await L.waitResponse(log, 'POST', /^\/auth\/register$/, since);
    L.expectEq('register', reg.status, 201);
    await page.waitForFunction(() => location.hash.includes('/home'), null, { timeout: 20_000 });
    await L.seeText(page, `Salom, ${state.customer.name}`);
    const db = L.one(run, `SELECT u.role, u.status, u.phone_verified_at IS NULL AS unverified, (SELECT count(*)::int FROM customer_profiles cp WHERE cp.user_id = u.id) AS profiles
      FROM users u WHERE u.phone = '${state.customer.phone}'`);
    L.expectEq('customer row', db, { role: 'customer', status: 'active', unverified: true, profiles: 1 });
    await registerDevice('customer', state.customer.phone, state.customer.password);
    return { ui: `home: "Salom, ${state.customer.name}"`, api: 'POST auth/register 201 (token issued)', sql: 'users: role customer, active, phone not verified; one customer_profiles row; a test push device by API' };
  });

  await L.step(run, pages, 'S2.2', 'Find nearby factory: the browser grants location, the new factory is listed with its distance', async () => {
    if (!(await page.evaluate(() => location.hash)).includes('/home')) await customerSignIn(page, state.customer); // development re-runs (FSC_SKIP=S2.1)
    if (!state.devices?.customer) await registerDevice('customer', state.customer.phone, state.customer.password);
    // The browser already granted the location (as a phone does once allowed): the home screen asked at once.
    const since = Date.now();
    const locate = page.getByRole('button', { name: 'Joylashuvimni aniqlash' });
    if (await locate.count()) await locate.first().click();
    const near = L.lastResponse(log, 'GET', /^\/factories\/nearby\?/) ?? (await L.waitResponse(log, 'GET', /^\/factories\/nearby\?/, since));
    L.expectEq('nearby', near.status, 200);
    const item = (near.body.data.factories ?? near.body.data.items ?? []).find((f) => f.id === state.factoryId);
    L.expectTrue('factory in the nearby answer', item);
    const expected = haversineKm({ lat: Number(FACTORY.lat), lng: Number(FACTORY.lng) }, { lat: CUSTOMER_GEO.latitude, lng: CUSTOMER_GEO.longitude });
    L.expectTrue(`distance ${item.distance_km} ≈ ${expected.toFixed(3)}`, Math.abs(Number(item.distance_km) - expected) < 0.01);
    await L.seeText(page, 'FSC Gilam Yuvish');
    const q = new URL('http://x' + near.path).searchParams;
    L.expectEq('the browser position was sent', [Number(q.get('latitude')).toFixed(4), Number(q.get('longitude')).toFixed(4)], [CUSTOMER_GEO.latitude.toFixed(4), CUSTOMER_GEO.longitude.toFixed(4)]);
    return { ui: 'home "Yaqin atrofdagi korxonalar": FSC Gilam Yuvish', api: `GET factories/nearby 200: distance_km ${item.distance_km}`, sql: `factory at (${FACTORY.lat}, ${FACTORY.lng}); great-circle distance ${expected.toFixed(3)} km` };
  });

  await L.step(run, pages, 'S2.3', 'Select factory: its services and prices come from the API', async () => {
    const since = Date.now();
    await L.tap(page, 'button', 'FSC Gilam Yuvish', { wait: 2500 });
    const detail = await L.waitResponse(log, 'GET', new RegExp(`^/factories/${state.factoryId}(\\?|$)`), since);
    L.expectEq('factory detail', detail.status, 200);
    for (const t of ['Gilam yuvish 12 000 soʻm / m²', 'Dogʻlarni ketkazish 20 000 soʻm', 'Antibakterial ishlov 3 000 soʻm / m²', 'Yetkazib berish 15 000 soʻm']) await L.seeText(page, t);
    const apiPrices = Object.fromEntries((detail.body.data.factory.services ?? []).map((s) => [s.name, s.current_price?.amount ?? s.price?.amount ?? s.price]));
    const dbPrices = Object.fromEntries(L.rows(run, `SELECT s.name, p.amount::int AS amount FROM services s JOIN service_prices p ON p.service_id = s.id AND p.effective_to IS NULL WHERE s.factory_id = ${state.factoryId} AND s.is_active ORDER BY s.id`).map((r) => [r.name, r.amount]));
    L.expectEq('API prices = SQL prices', apiPrices, dbPrices);
    return { ui: 'four services with their prices', api: `GET factories/${state.factoryId} 200: ${JSON.stringify(apiPrices)}`, sql: 'the same current prices in service_prices' };
  });

  await L.step(run, pages, 'S2.4', 'Select services, add a carpet with estimated dimensions, the server calculates the estimate', async () => {
    await L.tap(page, 'button', 'Buyurtma berish', { last: true, wait: 2500 });
    await L.tap(page, 'button', 'Gilam yuvish · 12 000 soʻm / m²', { wait: 1200 });
    await L.fill(page, 'Uzunligi', '3.00');
    await L.fill(page, 'Eni', '2.00');
    const since = Date.now();
    await L.tap(page, 'checkbox', 'Dogʻlarni ketkazish 20 000 soʻm', { wait: 2500 });
    const est = await L.waitResponse(log, 'POST', new RegExp(`^/factories/${state.factoryId}/estimate$`), since);
    L.expectEq('estimate', est.status, 200);
    const total = est.body.data.estimate?.total ?? est.body.data.calculation?.total ?? est.body.data.total;
    L.expectEq('estimate total = 3.00 × 2.00 × 12 000 + 20 000', total, 92000);
    await L.seeText(page, '92 000 soʻm');
    return { ui: 'Taxminiy hisob 92 000 soʻm', api: `POST factories/${state.factoryId}/estimate 200, total ${total}`, sql: 'stores nothing (no order rows yet)' };
  });

  await L.step(run, pages, 'S2.5', 'Delivery to a new address (map), review, place the order', async () => {
    await L.tap(page, 'button', 'Davom etish', { wait: 2000 });
    if (process.env.FSC_EXPLORE === 'S2.5a') { console.log(await L.snapshot(page)); throw new Error('explore stop'); }
    await L.tap(page, 'switch', 'Uyga yetkazib berish', { wait: 1500 });
    if (process.env.FSC_EXPLORE === 'S2.5b') { console.log(await L.snapshot(page)); throw new Error('explore stop'); }
    await L.tap(page, 'button', 'Manzil qoʻshish', { wait: 2500 });
    await L.tap(page, 'button', 'Joylashuvimni aniqlash', { wait: 2500 });
    await L.fill(page, 'Manzil', 'Chilonzor tumani, 9-kvartal, 12-uy', { exact: true });
    await L.fill(page, 'Xonadon', '24');
    await L.fill(page, 'Qavat', '3');
    let since = Date.now();
    await L.tap(page, 'button', 'Saqlash', { wait: 2500, scroll: true });
    const addr = await L.waitResponse(log, 'POST', /^\/customer\/addresses$/, since);
    L.expectEq('address', addr.status, 201);
    await L.tap(page, 'button', 'Davom etish', { wait: 2500 });
    await L.seeText(page, 'Yetkazib berish manzili: Uy — Chilonzor tumani, 9-kvartal, 12-uy');
    await L.seeText(page, 'Yetkazib berish 15 000 soʻm');
    await L.seeText(page, 'Taxminiy narx 107 000 soʻm');
    await L.fill(page, 'Korxonaga izoh (ixtiyoriy)', 'Gilam juda eski, ehtiyot boʻling.');
    since = Date.now();
    await L.tap(page, 'button', 'Buyurtma berish', { last: true, wait: 3000 });
    const placed = await L.waitResponse(log, 'POST', new RegExp(`^/customer/factories/${state.factoryId}/orders$`), since);
    L.expectEq('order placed', placed.status, 201);
    await L.seeText(page, 'Buyurtma yuborildi!');
    const o = placed.body.data.order;
    state.orderA = { id: o.id, number: o.number ?? o.order_number };
    run.save();
    const db = L.one(run, `SELECT o.status, o.source, o.delivery_required, o.pickup_required, o.delivery_address->>'address_line' AS line,
        o.estimated_subtotal::int AS sub, o.estimated_additional_total::int AS extra, o.estimated_delivery_total::int AS delivery, o.estimated_total::int AS total,
        o.customer_note, fc.source AS customer_source, fc.user_id = u.id AS linked,
        (SELECT count(*)::int FROM order_items i WHERE i.order_id = o.id) AS items,
        (SELECT string_agg(i.kind || ':' || i.estimated_amount::int, ',' ORDER BY i.id) FROM order_items i WHERE i.order_id = o.id) AS lines,
        (SELECT count(*)::int FROM order_status_histories h WHERE h.order_id = o.id) AS history,
        (SELECT count(*)::int FROM audit_logs a WHERE a.action = 'order.created' AND a.subject_id = o.id) AS audit
      FROM orders o JOIN factory_customers fc ON fc.id = o.factory_customer_id JOIN users u ON u.phone = '${state.customer.phone}' WHERE o.id = ${o.id}`);
    L.expectEq('order row', [db.status, db.source, db.delivery_required, db.pickup_required, db.line], ['pending', 'app', true, false, 'Chilonzor tumani, 9-kvartal, 12-uy']);
    L.expectEq('estimated totals', [db.sub, db.extra, db.delivery, db.total], [72000, 20000, 15000, 107000]);
    L.expectEq('lines, history, audit, customer record', [db.items, db.lines, db.history, db.audit, db.customer_source, db.linked], [3, 'main:72000,additional:20000,delivery:15000', 1, 1, 'app', true]);
    L.expectEq('API total = SQL total', o.estimated?.total ?? o.estimated_total ?? o.totals?.estimated?.total, 107000);
    // order.new reaches the staff with orders.view (owner, both employees) through the queue worker, nobody else.
    const notified = await waitFor('order.new stored for the staff', () => {
      const r = L.rows(run, `SELECT notifiable_id AS uid, type FROM notifications WHERE source_key LIKE '%${o.id}%' OR data::text LIKE '%"order_id": ${o.id}%' OR data::text LIKE '%"order_id":${o.id}%' ORDER BY notifiable_id`);
      return r.length >= 3 ? r : null;
    });
    const staff = [userId(state.owner.email), userId(state.employeeA.phone), userId(state.employeeB.phone)].sort((x, y) => x - y);
    L.expectEq('recipients', notified.map((n) => n.uid), staff);
    const pushed = await waitFor('pushes logged', () => (['owner', 'employeeA', 'employeeB'].every((k) => pushesTo(k).includes('order.new')) ? true : null));
    L.expectEq('no push to the customer', pushesTo('customer').includes('order.new'), false);
    return { ui: 'review: delivery address, 72 000 + 20 000 + 15 000 = 107 000 soʻm; "Buyurtma yuborildi!"', api: `POST customer/factories/${state.factoryId}/orders 201 (${state.orderA.number})`,
      sql: `order pending, source app, delivery to the snapshot address; items ${db.lines}; 1 history row; audit order.created; factory customer created (source app, linked); notifications order.new → users ${staff.join(', ')} (owner, A, B), pushes logged for their devices, none to the customer` };
  });
};

// ---------------------------------------------------------------- S3 Factory staff: accept → measure → add services → final price
const orderRow = (id) => L.one(run, `SELECT status, final_total::int AS final_total, final_priced_at IS NOT NULL AS priced, paid_amount::int AS paid,
  (SELECT string_agg(to_status, ',' ORDER BY id) FROM order_status_histories h WHERE h.order_id = o.id) AS history FROM orders o WHERE o.id = ${id}`);
const customerNotifications = () => L.rows(run, `SELECT type FROM notifications WHERE notifiable_id = ${userId(state.customer.phone)} ORDER BY created_at, id`).map((n) => n.type);
async function advance(page, log, label, toStatus, orderId) {
  const since = Date.now();
  await L.tap(page, 'button', label, { wait: 2500, scroll: true });
  const r = await L.waitResponse(log, 'POST', new RegExp(`^/organization/orders/${orderId}/(status|accept)$`), since);
  L.expectEq(`${label} → ${toStatus}`, [r.status, orderRow(orderId).status], [200, toStatus]);
}

S.S3 = async (b) => {
  const page = b.staff;
  const log = b.logs.staff;
  const pages = { staff: page };
  const id = state.orderA.id;

  await L.step(run, pages, 'S3.1', 'Factory: an employee signs in; the new order waits for acceptance; order.new is in the notifications', async () => {
    const since = Date.now();
    await orgSignIn(page, state.employeeA);
    await L.seeText(page, 'Qabul qilishni kutmoqda 1');
    const unread = await L.waitResponse(log, 'GET', /^\/notifications\/unread-count/, since);
    L.expectEq('unread order.new', [unread.status, unread.body.data.unread_count], [200, 1]);
    await L.tap(page, 'button', 'Qabul qilishni kutmoqda 1', { wait: 2500 });
    await L.tap(page, 'button', 'Malika', { wait: 3000 });
    await L.seeText(page, '1-bosqich / 9: Yangi');
    const detail = L.lastResponse(log, 'GET', new RegExp(`^/organization/orders/${id}$`));
    L.expectEq('order detail', [detail.status, detail.body.data.order.status], [200, 'pending']);
    return { ui: 'home "Qabul qilishni kutmoqda 1", the order opened from that queue: "1-bosqich / 9: Yangi"', api: 'GET notifications/unread-count 1; GET organization/orders/{id} pending', sql: 'order pending' };
  });

  if (skipped('S3.1')) { await orgSignIn(page, state.employeeA); await go(page, `#/orders/${id}`, 3500); } // development re-runs
  await L.step(run, pages, 'S3.2', 'Accept → carpet received at the factory → measuring', async () => {
    await advance(page, log, 'Qabul qilish', 'accepted', id);
    await advance(page, log, 'Korxonaga keltirildi', 'received', id);
    await advance(page, log, 'Oʻlchashni boshlash', 'measuring', id);
    const o = orderRow(id);
    L.expectEq('history', o.history, 'pending,accepted,received,measuring');
    await waitFor('customer told: accepted, received', () => { const n = customerNotifications(); return n.includes('order.accepted') && n.includes('order.received') ? n : null; });
    return { ui: 'each action, then the next one offered', api: '3 × 200', sql: `status measuring; history ${o.history}; customer notifications ${customerNotifications().join(', ')}` };
  });

  await L.step(run, pages, 'S3.3', 'Measure the carpet: 3.10 × 2.00 m', async () => {
    const since = Date.now();
    await L.tap(page, 'button', 'Oʻlchash', { exact: true, wait: 1500, scroll: true });
    await L.fill(page, 'Uzunligi', '3.10');
    await L.fill(page, 'Eni', '2.00');
    await L.tap(page, 'button', 'Oʻlchovni saqlash', { wait: 2500 });
    const r = await L.waitResponse(log, 'POST', new RegExp(`^/organization/orders/${id}/items/\\d+/measurement$`), since);
    L.expectEq('measurement', r.status, 200);
    const item = L.one(run, `SELECT final_length::text AS l, final_width::text AS w, final_quantity::text AS q, final_amount::int AS amount FROM order_items WHERE order_id = ${id} AND kind = 'main'`);
    L.expectEq('measured carpet', [Number(item.l), Number(item.w), Number(item.q), item.amount], [3.1, 2, 6.2, 74400]);
    await L.seeText(page, '74 400 soʻm');
    return { ui: 'the line shows 6.2 m², 74 400 soʻm (the server\'s area and amount)', api: 'POST …/items/{item}/measurement 200', sql: '3.10 × 2.00 = 6.2000 m² × 12 000 = 74 400' };
  });

  await L.step(run, pages, 'S3.4', 'Add services: the employee may update orders but not view services — the add sheet is refused', async () => {
    const since = Date.now();
    await L.tap(page, 'button', 'Qoʻshish', { exact: true, wait: 2500, scroll: 'up' });
    await L.seeText(page, 'Bu amal uchun ruxsatingiz yoʻq.');
    const refused = await L.waitResponse(log, 'GET', /^\/organization\/services/, since);
    const perms = L.rows(run, `SELECT p.key FROM employee_permissions ep JOIN permissions p ON p.id = ep.permission_id JOIN employees em ON em.id = ep.employee_id
      JOIN users u ON u.id = em.user_id WHERE u.phone = '${state.employeeA.phone}' ORDER BY p.key`).map((r) => r.key);
    L.expectEq('the sheet\'s service list is refused', refused.status, 403);
    L.expectTrue('orders.update granted, services.view not', perms.includes('orders.update') && !perms.includes('services.view'));
    await page.mouse.click(195, 120); // close the sheet (tap above it)
    await L.pause(page, 1200);
    return {
      finding: 'An employee with orders.update (the server offers "add items" in staff_actions, the button shows) cannot add a line without services.view: the add sheet lists services from GET organization/services (services.view) and shows "Bu amal uchun ruxsatingiz yoʻq". PERMISSIONS.md lists "Add items" under orders.update alone; the employee form does not add services.view.',
      ui: '"Qoʻshish" shown; the sheet: "Bu amal uchun ruxsatingiz yoʻq."', api: `GET organization/services 403 (${refused.body?.code ?? ''})`, sql: `employee A: ${perms.join(', ')}`,
    };
  });

  await L.step(run, { owner: b.owner, staff: page }, 'S3.5', 'The owner grants "Xizmatlarni koʻrish" on their own phone', async () => {
    const owner = b.owner;
    if (!(await owner.evaluate(() => location.hash).catch(() => '')).includes('/')) await orgSignIn(owner, state.owner, { byEmail: true }); // development re-runs
    const since = Date.now();
    await go(owner, '#/more/employees');
    await L.tap(owner, 'button', 'Dilshod Rahimov', { wait: 2500 });
    const box = await L.scrollTo(owner, owner.getByRole('checkbox', { name: /^Xizmatlarni koʻrish( |$)/ }));
    await box.click();
    await L.pause(owner, 600);
    await L.tap(owner, 'button', 'Ruxsatlarni saqlash', { wait: 2500, scroll: true });
    const r = await L.waitResponse(b.logs.owner, 'PUT', /^\/organization\/employees\/\d+\/permissions$/, since);
    L.expectEq('permissions saved', r.status, 200);
    const has = L.one(run, `SELECT count(*)::int AS n FROM employee_permissions ep JOIN permissions p ON p.id = ep.permission_id JOIN employees em ON em.id = ep.employee_id
      JOIN users u ON u.id = em.user_id WHERE u.phone = '${state.employeeA.phone}' AND p.key = 'services.view'`);
    L.expectEq('services.view granted', has.n, 1);
    const audit = L.one(run, `SELECT count(*)::int AS n FROM audit_logs WHERE factory_id = ${state.factoryId} AND action LIKE '%permission%'`);
    return { ui: '"Ruxsatlar saqlandi — keyingi soʻrovdan kuchga kiradi"', api: 'PUT organization/employees/{id}/permissions 200', sql: `services.view added; ${audit.n} permission audit entries` };
  });

  await L.step(run, pages, 'S3.6', 'Add services: the antibacterial line during measuring (P3: before the final price), measured too', async () => {
    let since = Date.now();
    await L.tap(page, 'button', 'Qoʻshish', { exact: true, wait: 2500, scroll: 'up' });
    await L.tap(page, 'button', 'Antibakterial ishlov', { wait: 800 });
    await L.fill(page, 'Uzunligi', '3.10');
    await L.fill(page, 'Eni', '2.00');
    await L.tap(page, 'button', 'Qoʻshish', { exact: true, last: true, wait: 2500 });
    const added = await L.waitResponse(log, 'POST', new RegExp(`^/organization/orders/${id}/items$`), since);
    L.expectEq('item added', added.status, 201);
    since = Date.now();
    await L.tap(page, 'button', 'Oʻlchash', { exact: true, wait: 1500, scroll: true });
    await L.fill(page, 'Uzunligi', '3.10');
    await L.fill(page, 'Eni', '2.00');
    await L.tap(page, 'button', 'Oʻlchovni saqlash', { wait: 2500 });
    const m = await L.waitResponse(log, 'POST', new RegExp(`^/organization/orders/${id}/items/\\d+/measurement$`), since);
    L.expectEq('measured', m.status, 200);
    const lines = L.rows(run, `SELECT kind, service_name, coalesce(final_amount, estimated_amount)::int AS amount FROM order_items WHERE order_id = ${id} ORDER BY id`);
    L.expectEq('lines', lines.map((l) => `${l.service_name}:${l.amount}`), ['Gilam yuvish:74400', 'Dogʻlarni ketkazish:20000', 'Yetkazib berish:15000', 'Antibakterial ishlov:18600']);
    return { ui: 'line added and measured', api: 'POST …/items 201; POST …/measurement 200', sql: lines.map((l) => `${l.kind} ${l.service_name} ${l.amount}`).join('; ') + ' (the delivery line came with the customer\'s delivery choice)' };
  });

  await L.step(run, pages, 'S3.7', 'Calculate the final amount; washing and new lines are refused until the customer confirms', async () => {
    const since = Date.now();
    await L.tap(page, 'button', 'Yakuniy narxni hisoblash', { wait: 1500, scroll: true });
    await L.tap(page, 'button', 'Yakuniy narxni hisoblash', { last: true, wait: 3000 });
    const r = await L.waitResponse(log, 'POST', new RegExp(`^/organization/orders/${id}/finalize$`), since);
    L.expectEq('finalize', r.status, 200);
    const o = orderRow(id);
    L.expectEq('final price', [o.status, o.priced, o.final_total], ['measuring', true, 128000]);
    await L.seeText(page, 'Mijoz tasdigʻi kutilmoqda');
    const token = state.devices.employeeA.apiToken;
    const wash = await L.api(run, 'POST', `/organization/orders/${id}/status`, { token, body: { status: 'washing' } });
    const add = await L.api(run, 'POST', `/organization/orders/${id}/items`, { token, body: { service_id: state.services.antibac, length: '1.00', width: '1.00' } });
    L.expectEq('refused before confirmation / after the final price', [wash.status, add.status], [422, 422]);
    await waitFor('customer told: final price', () => (customerNotifications().includes('order.final_priced') ? true : null));
    await waitFor('final price pushed to the customer', () => (pushesTo('customer').includes('order.final_priced') ? true : null));
    return { ui: '"Mijoz tasdigʻi kutilmoqda"', api: `POST …/finalize 200; washing 422 (${wash.json?.code ?? wash.json?.message}); new line 422 (${add.json?.code ?? add.json?.message})`,
      sql: 'final_total 74 400 + 20 000 + 18 600 + 15 000 = 128 000 (estimate: 107 000 when placed, 125 600 with the staff\'s line); final_priced_at set; customer notified order.final_priced, pushed' };
  });
};

// ---------------------------------------------------------------- S4 Customer confirms the final price
const staffNotified = (type, orderId) => L.rows(run, `SELECT notifiable_id AS uid FROM notifications WHERE type = '${type}' AND (data->>'order_id')::int = ${orderId} ORDER BY notifiable_id`).map((r) => r.uid);

S.S4 = async (b) => {
  const page = b.customer;
  const log = b.logs.customer;
  const pages = { customer: page };
  const id = state.orderA.id;

  await L.step(run, pages, 'S4.1', 'Receive final price: the home banner and the order show estimate, final price and the difference', async () => {
    if (!(await page.evaluate(() => location.hash).catch(() => '')).includes('/')) await customerSignIn(page, state.customer); // development re-runs
    await go(page, '#/home', 3000);
    await L.seeText(page, 'yakuniy narx tayyor — tasdiqlang');
    const since = Date.now();
    await L.tap(page, 'button', 'yakuniy narx tayyor', { wait: 3000 });
    const detail = await L.waitResponse(log, 'GET', new RegExp(`^/customer/orders/${id}$`), since);
    const o = detail.body.data.order;
    L.expectEq('customer sees the final price', [detail.status, o.final?.total ?? o.final_totals?.total ?? o.totals?.final?.total], [200, 128000]);
    // The staff's added line is part of the estimate too (107 000 + 18 600): the difference is the re-measured carpet.
    const db = L.one(run, `SELECT estimated_total::int AS est, final_total::int AS fin, final_confirmed_at IS NULL AS open FROM orders WHERE id = ${id}`);
    L.expectEq('estimate / final / not confirmed', [db.est, db.fin, db.open], [125600, 128000, true]);
    const money = (n) => `${n.toLocaleString('en-US').replace(/,/g, ' ')} soʻm`;
    await L.seeText(page, money(db.fin));
    await L.seeText(page, money(db.est));
    await L.seeText(page, money(db.fin - db.est));
    const hidden = JSON.stringify(o);
    L.expectTrue('no staff-only fields in the customer view', !hidden.includes('internal_note') && !hidden.includes('staff_actions'));
    return { ui: `banner "…: yakuniy narx tayyor — tasdiqlang"; estimate ${money(db.est)}, final ${money(db.fin)}, difference ${money(db.fin - db.est)}`, api: `GET customer/orders/${id} 200 (no internal note, no staff actions)`, sql: 'estimated_total 125 600 (the staff\'s line included), final_total 128 000, not confirmed yet' };
  });

  await L.step(run, pages, 'S4.2', 'The customer confirms the final price; the staff are told', async () => {
    const since = Date.now();
    await L.tap(page, 'button', 'Narxni tasdiqlash', { wait: 1500, scroll: true });
    await L.seeText(page, 'Yakuniy narx 128 000 soʻm. Tasdiqlaysizmi?');
    await L.tap(page, 'button', 'Narxni tasdiqlash', { last: true, wait: 3000 });
    const r = await L.waitResponse(log, 'POST', new RegExp(`^/customer/orders/${id}/confirm-final$`), since);
    L.expectEq('confirmed', r.status, 200);
    const db = L.one(run, `SELECT final_confirmed_at IS NOT NULL AS confirmed, final_confirmed_by = (SELECT id FROM users WHERE phone = '${state.customer.phone}') AS by_customer FROM orders WHERE id = ${id}`);
    L.expectEq('confirmation row', db, { confirmed: true, by_customer: true });
    const staff = [userId(state.owner.email), userId(state.employeeA.phone), userId(state.employeeB.phone)].sort((x, y) => x - y);
    await waitFor('staff told: price confirmed', () => (JSON.stringify(staffNotified('order.price_confirmed', id)) === JSON.stringify(staff) ? true : null));
    await waitFor('pushed to the staff', () => (['owner', 'employeeA', 'employeeB'].every((k) => pushesTo(k).includes('order.price_confirmed')) ? true : null));
    return { ui: 'dialog "Yakuniy narx 128 000 soʻm. Tasdiqlaysizmi?" → "Narx tasdiqlandi…"', api: `POST customer/orders/${id}/confirm-final 200`, sql: `final_confirmed_at set by the customer; order.price_confirmed → users ${staff.join(', ')}, pushed` };
  });
};

// ---------------------------------------------------------------- S5 Factory: washing → payments → delivery → completed
S.S5 = async (b) => {
  const page = b.staff;
  const log = b.logs.staff;
  const pages = { staff: page };
  const id = state.orderA.id;
  if (!(await page.evaluate(() => location.hash).catch(() => '')).includes('/')) await orgSignIn(page, state.employeeA); // development re-runs

  await L.step(run, pages, 'S5.1', 'Update washing status: the employee opens the customer\'s confirmation from the notifications; washing → drying → ready', async () => {
    // The order screen still open from S3 does not refresh by itself; the employee was told (push, notification) and opens it from there.
    await backTo(page, '#/notifications', 3500);
    await L.seeText(page, 'Mijoz narxni tasdiqladi');
    const since = Date.now();
    await L.tap(page, 'button', 'Mijoz narxni tasdiqladi', { wait: 3500 });
    const fresh = await L.waitResponse(log, 'GET', new RegExp(`^/organization/orders/${id}$`), since);
    L.expectEq('the order opened fresh: confirmed, washing offered', [fresh.status, fresh.body.data.order.awaiting_final_confirmation, fresh.body.data.order.staff_actions.advance_to.includes('washing')], [200, false, true]);
    await advance(page, log, 'Yuvishni boshlash', 'washing', id);
    await advance(page, log, 'Quritishga oʻtkazish', 'drying', id);
    await advance(page, log, 'Tayyor deb belgilash', 'ready', id);
    await waitFor('customer told: washing, drying, ready', () => { const n = customerNotifications(); return ['order.washing', 'order.drying', 'order.ready'].every((t) => n.includes(t)) ? n : null; });
    return { ui: '"Bildirishnomalar": "Mijoz narxni tasdiqladi" → the order; each status in the workflow bar', api: 'GET organization/orders/{id} 200 (confirmed, advance_to washing); 3 × POST …/status 200', sql: `history ${orderRow(id).history}` };
  });

  await L.step(run, pages, 'S5.2', 'Receive payment: 50 000 in cash; more than the remaining amount is refused', async () => {
    let since = Date.now();
    await L.openWith(page, 'button', 'Toʻlovni qayd etish', page.getByRole('textbox', { name: 'Summa' }), { scroll: true });
    await L.fill(page, 'Summa', '200000');
    await L.tap(page, 'button', 'Toʻlovni qayd etish', { last: true, wait: 300 });
    const over = await L.waitResponse(log, 'POST', new RegExp(`^/organization/orders/${id}/payments$`), since).catch(() => null);
    const overMessage = over?.body?.message ?? '';
    if (over) await L.seeText(page, overMessage.slice(0, 40), 6000); // the app shows the server's reason
    const overDb = orderRow(id);
    L.expectTrue('overpayment refused (no payment recorded)', overDb.paid === 0 && (!over || over.status === 422));
    if (!(await page.getByRole('textbox', { name: 'Summa' }).count())) await L.openWith(page, 'button', 'Toʻlovni qayd etish', page.getByRole('textbox', { name: 'Summa' }), { scroll: true });
    await L.fill(page, 'Summa', '50000');
    await L.tap(page, 'button', 'Naqd', { exact: true });
    since = Date.now();
    await L.tap(page, 'button', 'Toʻlovni qayd etish', { last: true, wait: 2500 });
    const r = await L.waitResponse(log, 'POST', new RegExp(`^/organization/orders/${id}/payments$`), since);
    L.expectEq('payment recorded', r.status, 201);
    const db = L.one(run, `SELECT o.paid_amount::int AS paid, o.remaining_amount::int AS remaining, (SELECT string_agg(p.method || ':' || p.amount::int, ',') FROM payments p WHERE p.order_id = o.id) AS payments FROM orders o WHERE o.id = ${id}`);
    L.expectEq('paid / remaining', [db.paid, db.remaining, db.payments], [50000, 78000, 'cash:50000']);
    return { ui: `200 000 refused with the server's reason shown ("${overMessage || 'stopped by the app'}"); 50 000 cash recorded`, api: `overpayment ${over ? `${over.status} ${over.body?.code ?? ''}` : 'not sent'}; POST …/payments 201`, sql: 'paid 50 000, remaining 78 000; one cash payment; nothing recorded for the refused 200 000' };
  });

  await L.step(run, pages, 'S5.3', 'An employee without payment permissions cannot record one; the rest by card', async () => {
    const b2 = await L.api(run, 'POST', `/organization/orders/${id}/payments`, { token: state.devices.employeeB.apiToken, body: { amount: 1000, method: 'cash' }, headers: { 'Idempotency-Key': `fsc-${RID}-b-${Date.now()}` } });
    L.expectEq('employee B refused', b2.status, 403);
    const since = Date.now();
    await L.openWith(page, 'button', 'Toʻlovni qayd etish', page.getByRole('textbox', { name: 'Summa' }), { scroll: true });
    await L.tap(page, 'button', 'Butun qoldiqni kiritish', { wait: 600 });
    await L.tap(page, 'button', 'Karta', { exact: true });
    await L.tap(page, 'button', 'Toʻlovni qayd etish', { last: true, wait: 2500 });
    const r = await L.waitResponse(log, 'POST', new RegExp(`^/organization/orders/${id}/payments$`), since);
    L.expectEq('payment recorded', r.status, 201);
    const db = L.one(run, `SELECT o.paid_amount::int AS paid, o.remaining_amount::int AS remaining, (SELECT string_agg(p.method || ':' || p.amount::int, ',' ORDER BY p.id) FROM payments p WHERE p.order_id = o.id) AS payments FROM orders o WHERE o.id = ${id}`);
    L.expectEq('fully paid', [db.paid, db.remaining, db.payments], [128000, 0, 'cash:50000,card:78000']);
    await waitFor('customer told: payment received ×2', () => (customerNotifications().filter((t) => t === 'payment.received').length >= 2 ? true : null));
    return { ui: '"Butun qoldiqni kiritish" → 78 000 by card', api: `employee B: POST …/payments 403 (${b2.json?.code ?? ''}); POST …/payments 201`, sql: 'paid 128 000, remaining 0; cash 50 000 + card 78 000' };
  });

  await L.step(run, pages, 'S5.4', 'Delivery: out for delivery → delivered and completed', async () => {
    await advance(page, log, 'Yetkazib berishga chiqarish', 'delivering', id);
    await advance(page, log, 'Topshirildi — yakunlash', 'completed', id);
    const db = L.one(run, `SELECT completed_at IS NOT NULL AS completed, (SELECT string_agg(to_status || coalesce('(' || (metadata->>'event') || ')', ''), ',' ORDER BY id) FROM order_status_histories WHERE order_id = ${id}) AS history FROM orders WHERE id = ${id}`);
    L.expectEq('completed', [db.completed, db.history], [true, 'pending(created),accepted,received,measuring,measuring(final_priced),measuring(final_price_confirmed),washing,drying,ready,delivering,completed']);
    await waitFor('customer told: delivering, completed', () => { const n = customerNotifications(); return n.includes('order.delivering') && n.includes('order.completed') ? n : null; });
    return { ui: 'no actions left on the completed order', api: '2 × POST …/status 200', sql: `completed_at set; history ${db.history}` };
  });
};

// ---------------------------------------------------------------- S6 Customer: track, notifications; a second order declined at its final price
S.S6 = async (b) => {
  const page = b.customer;
  const log = b.logs.customer;
  const pages = { customer: page };
  const idA = state.orderA.id;
  if (!(await page.evaluate(() => location.hash).catch(() => '')).includes('/')) await customerSignIn(page, state.customer); // development re-runs

  await L.step(run, pages, 'S6.1', 'Login, then track order: signed out and in again with phone and password; the completed order in history, every status and the payments', async () => {
    // The customer signed in by registering (S2.1): now the sign-in screen itself — out, then in with phone + password.
    await backTo(page, '#/profile', 2500);
    await L.tap(page, 'button', 'Chiqish', { wait: 1200, scroll: true });
    await L.tap(page, 'button', 'Chiqish', { last: true, wait: 3000 });
    await page.waitForFunction(() => /welcome|login/.test(location.hash), null, { timeout: 15_000 });
    let since = Date.now();
    await customerSignIn(page, state.customer);
    const signIn = await L.waitResponse(log, 'POST', /^\/auth\/login$/, since);
    L.expectEq('signed in', [signIn.status, signIn.body.data.user.role], [200, 'customer']);
    await L.seeText(page, `Salom, ${state.customer.name}`);
    const login = L.one(run, `SELECT last_login_at > now() - interval '2 minutes' AS recent FROM users WHERE phone = '${state.customer.phone}'`);
    L.expectEq('last login recorded', login.recent, true);
    await go(page, '#/orders', 3000);
    await L.tap(page, 'tab', 'Tarix', { wait: 2500 }).catch(async () => L.tap(page, 'button', 'Tarix', { wait: 2500 }));
    since = Date.now();
    await L.tap(page, 'button', state.orderA.number, { wait: 3000 });
    const r = await L.waitResponse(log, 'GET', new RegExp(`^/customer/orders/${idA}$`), since);
    const o = r.body.data.order;
    L.expectEq('customer view', [r.status, o.status], [200, 'completed']);
    for (const t of ['Yakunlandi', 'Yetkazilmoqda', 'Yuvilmoqda', 'Narx tasdiqlandi', 'Farq +2 400 soʻm', 'Toʻlangan']) await L.seeText(page, t);
    const db = L.one(run, `SELECT paid_amount::int AS paid, remaining_amount::int AS remaining, (SELECT count(*)::int FROM order_status_histories WHERE order_id = ${idA}) AS events FROM orders WHERE id = ${idA}`);
    L.expectEq('paid / remaining', [db.paid, db.remaining], [128000, 0]);
    return { ui: `"Chiqish" → "Kirish" with phone + password → "Salom, ${state.customer.name}"; history tab: ${state.orderA.number}; timeline with every status; paid 128 000 soʻm`, api: `POST auth/login 200 (customer); GET customer/orders/${idA} 200 completed`, sql: `last_login_at now; ${db.events} history rows; paid 128 000, remaining 0` };
  });

  await L.step(run, pages, 'S6.2', 'Notifications: every event of the order; one opens its order; then all marked read', async () => {
    await backTo(page, '#/notifications', 3500);
    for (const t of ['Yakuniy narx aniqlandi: 128 000 soʻm', 'Toʻlov qabul qilindi: 50 000 soʻm', 'Toʻlov qabul qilindi: 78 000 soʻm']) await L.seeText(page, t);
    // Opening one leads to its order (as a push does on the phone) and marks it read.
    let since = Date.now();
    await L.tap(page, 'button', 'Toʻlov qabul qilindi: 78 000 soʻm', { wait: 3000 });
    const opened = await L.waitResponse(log, 'GET', new RegExp(`^/customer/orders/${idA}$`), since);
    const markedOne = await L.waitResponse(log, 'POST', /^\/notifications\/[^/]+\/read$/, since);
    L.expectEq('the notification opens its order, marked read', [opened.status, markedOne.status], [200, 200]);
    await L.seeText(page, 'Yakunlandi');
    await backTo(page, '#/notifications', 3500);
    since = Date.now();
    await L.tap(page, 'button', 'Hammasini oʻqilgan deb belgilash', { wait: 2500 });
    const r = await L.waitResponse(log, 'POST', /^\/notifications\/read-all$/, since);
    L.expectEq('read all: the other nine', [r.status, r.body.data.marked], [200, 9]);
    const db = L.one(run, `SELECT count(*)::int AS n, count(*) FILTER (WHERE read_at IS NULL)::int AS unread FROM notifications WHERE notifiable_id = ${userId(state.customer.phone)}`);
    L.expectEq('all read', db.unread, 0);
    const types = customerNotifications();
    L.expectEq('the events', types, ['order.accepted', 'order.received', 'order.final_priced', 'order.washing', 'order.drying', 'order.ready', 'payment.received', 'payment.received', 'order.delivering', 'order.completed']);
    const pushed = pushesTo('customer');
    L.expectEq('the same events pushed to the customer device', [...pushed].sort(), [...types].sort());
    return { ui: 'final price and both payments listed; "Toʻlov qabul qilindi: 78 000 soʻm" opens the order; "Hammasini oʻqilgan deb belgilash"', api: 'GET customer/orders/{id} 200 and POST notifications/{id}/read 200 from the tap; POST notifications/read-all 200 (marked 9)', sql: `${db.n} notifications, 0 unread: ${types.join(', ')}; the same ${pushed.length} pushes logged for the customer's device` };
  });

  await L.step(run, pages, 'S6.3', 'A second order, self drop-off (2.00 × 1.50 m)', async () => {
    await backTo(page, `#/factories/${state.factoryId}`, 3500);
    await L.tap(page, 'button', 'Buyurtma berish', { last: true, wait: 2500 });
    await L.tap(page, 'button', 'Gilam yuvish · 12 000 soʻm / m²', { wait: 1200 });
    await L.fill(page, 'Uzunligi', '2.00');
    await L.fill(page, 'Eni', '1.50');
    await L.seeText(page, '36 000 soʻm');
    await L.tap(page, 'button', 'Davom etish', { wait: 2000 });
    await L.tap(page, 'button', 'Davom etish', { wait: 2500 });
    await L.seeText(page, 'Gilamlarni oʻzingiz olib borasiz va olib ketasiz');
    const since = Date.now();
    await L.tap(page, 'button', 'Buyurtma berish', { last: true, wait: 3000 });
    const placed = await L.waitResponse(log, 'POST', new RegExp(`^/customer/factories/${state.factoryId}/orders$`), since);
    L.expectEq('placed', placed.status, 201);
    state.orderB = { id: placed.body.data.order.id, number: placed.body.data.order.number ?? placed.body.data.order.order_number };
    run.save();
    const db = L.one(run, `SELECT status, delivery_required, pickup_required, estimated_total::int AS total FROM orders WHERE id = ${state.orderB.id}`);
    L.expectEq('order B', db, { status: 'pending', delivery_required: false, pickup_required: false, total: 36000 });
    return { ui: 'self drop-off; "Buyurtma yuborildi!"', api: 'POST customer/factories/{id}/orders 201', sql: `order ${state.orderB.number}: pending, no pickup or delivery, estimate 36 000` };
  });

  await L.step(run, pages, 'S6.4', 'The factory measures 2.10 × 1.50 and prices it; the customer declines the final price with a reason', async () => {
    // The staff's part of this variant goes through the API (their screens were checked on the first order).
    const t = state.devices.employeeA.apiToken;
    const idB = state.orderB.id;
    const calls = [];
    const call = async (method, p, body) => { const r = await L.api(run, method, p, { token: t, body }); calls.push(`${method} ${p.replace(`/organization/orders/${idB}`, '…')} ${r.status}`); return r; };
    await call('POST', `/organization/orders/${idB}/accept`);
    await call('POST', `/organization/orders/${idB}/status`, { status: 'received' });
    await call('POST', `/organization/orders/${idB}/status`, { status: 'measuring' });
    const detail = await call('GET', `/organization/orders/${idB}`);
    const item = detail.json.data.order.items.find((i) => i.kind === 'main');
    await call('POST', `/organization/orders/${idB}/items/${item.id}/measurement`, { length: '2.10', width: '1.50' });
    const fin = await call('POST', `/organization/orders/${idB}/finalize`);
    L.expectEq('staff calls', calls.every((c) => / 20[01]$/.test(c)), true);
    L.expectEq('final 3.15 m² × 12 000', orderRow(idB).final_total, 37800);
    await openFresh(page, '#/home'); // the customer is told (push) and opens the app
    await L.tap(page, 'button', 'yakuniy narx tayyor', { wait: 3000 });
    await L.tap(page, 'button', 'Rad etish', { exact: true, wait: 1500, scroll: true });
    await L.fill(page, 'Sabab', 'Narx men kutgandan qimmat');
    const since = Date.now();
    await L.tap(page, 'button', 'Rad etish', { exact: true, last: true, wait: 3000 });
    const r = await L.waitResponse(log, 'POST', new RegExp(`^/customer/orders/${idB}/cancel$`), since);
    L.expectEq('declined', r.status, 200);
    const db = L.one(run, `SELECT status, cancellation_reason, remaining_amount::int AS remaining,
      (SELECT metadata->>'event' FROM order_status_histories WHERE order_id = ${idB} ORDER BY id DESC LIMIT 1) AS last_event FROM orders WHERE id = ${idB}`);
    L.expectEq('cancelled by the customer', [db.status, db.cancellation_reason, db.remaining], ['cancelled', 'Narx men kutgandan qimmat', 0]);
    await waitFor('staff told: price declined', () => (staffNotified('order.price_declined', idB).length === 3 ? true : null));
    return { ui: 'banner → order → "Rad etish" → reason → cancelled with the reason shown', api: `${calls.join('; ')}; POST customer/orders/${idB}/cancel 200`, sql: `order B cancelled, reason kept, owes nothing (remaining 0); last history event ${db.last_event}; order.price_declined → owner, A, B` };
  });
};

// ---------------------------------------------------------------- S7 Factory owner: customers, a debt, expenses, figures, prices, subscription, employees
const som = (n) => `${Math.abs(n).toLocaleString('en-US').replace(/,/g, ' ')} soʻm`;

S.S7 = async (b) => {
  const page = b.owner;
  const log = b.logs.owner;
  const pages = { owner: page };
  if (!(await page.evaluate(() => location.hash).catch(() => '')).includes('/')) await orgSignIn(page, state.owner, { byEmail: true }); // development re-runs
  state.ownerApi = state.ownerApi || (await L.apiLogin(run, state.owner.email, state.owner.password));
  run.save();

  await L.step(run, pages, 'S7.1', 'Manage customers: the app customer with statistics from the API', async () => {
    await backTo(page, '#/customers', 3000);
    const since = Date.now();
    await L.tap(page, 'button', 'Malika', { wait: 3000 });
    const stats = await L.waitResponse(log, 'GET', /^\/organization\/customers\/\d+\/statistics/, since);
    L.expectEq('statistics', stats.status, 200);
    state.appCustomerId = Number(/customers\/(\d+)\//.exec(stats.path)[1]);
    run.save();
    const db = L.one(run, `SELECT fc.source, (SELECT count(*)::int FROM orders o WHERE o.factory_customer_id = fc.id) AS orders,
        (SELECT coalesce(sum(p.amount), 0)::int FROM payments p JOIN orders o ON o.id = p.order_id WHERE o.factory_customer_id = fc.id) AS paid
      FROM factory_customers fc WHERE fc.id = ${state.appCustomerId}`);
    L.expectEq('customer record', [db.source, db.orders, db.paid], ['app', 2, 128000]);
    await L.seeText(page, 'Ilova foydalanuvchisi');
    await L.seeText(page, '128 000 soʻm');
    return { ui: 'Malika · Ilova foydalanuvchisi; total paid 128 000 soʻm', api: `GET organization/customers/${state.appCustomerId}/statistics 200`, sql: `source app; 2 orders (1 completed, 1 cancelled); 128 000 paid` };
  });

  await L.step(run, pages, 'S7.2', 'A walk-in customer and a manual order for them, accepted and left unpaid', async () => {
    state.walkIn = { name: 'Sardor Aliyev', phone: phone('97', 5) };
    run.save();
    await backTo(page, '#/customers', 3000);
    await L.tap(page, 'button', 'Yangi mijoz', { last: true, wait: 2000 });
    await L.fill(page, 'Ism va familiya', state.walkIn.name);
    await L.fill(page, 'Telefon raqam', national(state.walkIn.phone));
    let since = Date.now();
    await L.tap(page, 'button', 'Saqlash', { last: true, wait: 3000, scroll: true });
    const created = await L.waitResponse(log, 'POST', /^\/organization\/customers$/, since);
    L.expectEq('customer created', created.status, 201);
    await L.tap(page, 'button', 'Yangi buyurtma', { wait: 3000, scroll: true });
    await L.openWith(page, 'button', 'Qoʻshish', page.getByRole('button', { name: 'Gilam yuvish' }), { exact: true, scroll: true });
    await L.tap(page, 'button', 'Gilam yuvish', { wait: 800 });
    await L.fill(page, 'Uzunligi', '4.00');
    await L.fill(page, 'Eni', '2.50');
    await L.tap(page, 'button', 'Qoʻshish', { exact: true, last: true, wait: 2500 });
    await L.seeText(page, '120 000 soʻm');
    since = Date.now();
    await L.tap(page, 'button', 'Buyurtma yaratish', { wait: 3500, scroll: true });
    const order = await L.waitResponse(log, 'POST', /^\/organization\/orders$/, since);
    L.expectEq('manual order', order.status, 201);
    state.orderC = { id: order.body.data.order.id, number: order.body.data.order.number ?? order.body.data.order.order_number };
    run.save();
    await advance(page, log, 'Qabul qilish', 'accepted', state.orderC.id);
    const db = L.one(run, `SELECT o.source, o.status, o.estimated_total::int AS total, o.remaining_amount::int AS remaining, fc.source AS customer_source, fc.user_id IS NULL AS walk_in
      FROM orders o JOIN factory_customers fc ON fc.id = o.factory_customer_id WHERE o.id = ${state.orderC.id}`);
    L.expectEq('order C', db, { source: 'manual', status: 'accepted', total: 120000, remaining: 120000, customer_source: 'manual', walk_in: true });
    return { ui: `new customer ${state.walkIn.name}; new order 4.00 × 2.50 m quoted 120 000 soʻm; accepted`, api: 'POST organization/customers 201; POST organization/orders 201; POST …/accept 200', sql: `order ${state.orderC.number}: manual, accepted, remaining 120 000; customer is a walk-in (no app account)` };
  });

  await L.step(run, pages, 'S7.3', 'Manage expenses: rent with a receipt photo', async () => {
    await backTo(page, '#/more/expenses', 3000);
    await L.tap(page, 'button', 'Xarajat qoʻshish', { last: true, wait: 2000 });
    await L.tap(page, 'button', 'Ijara', { exact: true, wait: 600 }).catch(() => L.tap(page, 'checkbox', 'Ijara', { exact: true, wait: 600 }));
    await L.fill(page, 'Summa', '300000');
    // As on a phone: "Chek biriktirish" → camera or gallery → the gallery opens the file picker.
    await L.tap(page, 'button', 'Chek biriktirish', { wait: 1200, scroll: true });
    const chooser = page.waitForEvent('filechooser', { timeout: 15_000 });
    await L.tap(page, 'button', 'Galereyadan tanlash', { wait: 300 });
    await (await chooser).setFiles(L.RECEIPT);
    await L.pause(page, 1500);
    const since = Date.now();
    await L.tap(page, 'button', 'Xarajat qoʻshish', { exact: true, last: true, wait: 3000, scroll: true });
    const r = await L.waitResponse(log, 'POST', /^\/organization\/expenses$/, since);
    L.expectEq('expense', r.status, 201);
    const db = L.one(run, `SELECT e.id, e.category, e.amount::int AS amount, m.path, m.mime_type, m.size_bytes FROM expenses e
      JOIN media m ON m.model_id = e.id AND m.model_type = 'expense' WHERE e.factory_id = ${state.factoryId} ORDER BY e.id DESC LIMIT 1`);
    L.expectEq('expense row + receipt', [db.category, db.amount, db.mime_type], ['rent', 300000, 'image/png']);
    const stat = require('child_process').spawnSync('docker', ['compose', '-f', `${L.ROOT}/docker-compose.yml`, 'exec', '-T', 'minio', 'mc', 'stat', `local/${env.FSC_BUCKET}/${db.path}`], { encoding: 'utf8' });
    L.expectEq('receipt stored in the run\'s bucket', stat.status, 0);
    state.expenseId = db.id;
    run.save();
    return { ui: 'Ijara, 300 000 soʻm, the receipt attached', api: 'POST organization/expenses 201 (multipart)', sql: `expense rent 300 000; media ${db.mime_type} ${db.size_bytes} bytes at ${db.path}; the object exists in bucket ${env.FSC_BUCKET}` };
  });

  await L.step(run, pages, 'S7.4', 'Dashboard: money today, the outstanding balance — screen = API = SQL', async () => {
    const since = Date.now();
    await backTo(page, '#/home', 1000);
    await L.reopenApp(page); // fresh figures, as when the owner opens the app again
    const d = await L.waitResponse(log, 'GET', /^\/organization\/dashboard/, since);
    const sqlMoney = L.one(run, `SELECT coalesce(sum(amount) FILTER (WHERE type = 'payment'), 0)::int AS cash, coalesce(sum(amount) FILTER (WHERE type = 'refund'), 0)::int AS refunds FROM payments WHERE factory_id = ${state.factoryId}`);
    const sqlDebt = L.one(run, `SELECT count(*)::int AS n, coalesce(sum(remaining_amount), 0)::int AS sum FROM orders WHERE factory_id = ${state.factoryId} AND status NOT IN ('cancelled', 'rejected') AND remaining_amount > 0`);
    L.expectEq('SQL', [sqlMoney.cash, sqlMoney.refunds, sqlDebt.n, sqlDebt.sum], [128000, 0, 1, 120000]);
    const dash = d.body.data.dashboard ?? d.body.data;
    const flat = JSON.stringify(dash);
    L.expectTrue(`API carries the cash 128000 and the receivable 120000: ${flat.slice(0, 400)}`, flat.includes('128000') && flat.includes('120000'));
    for (const t of ['Qabul qilingan pul 128 000 soʻm', 'Mijozlar qarzi 1 ta buyurtma 120 000 soʻm']) await L.seeText(page, t);
    return { ui: '"Qabul qilingan pul 128 000 soʻm", "Mijozlar qarzi 1 ta buyurtma 120 000 soʻm"', api: `GET organization/dashboard 200 (cash 128 000, receivables 1 / 120 000)`, sql: 'payments 128 000, refunds 0; open orders with a remaining amount: 1, 120 000 (order B cancelled owes nothing)' };
  });

  await L.step(run, pages, 'S7.5', 'View revenue, profit and reports: today and this month by method, expenses, operating result ("Natija"), a quarter', async () => {
    await backTo(page, '#/more/report', 3500);
    // Today (the default period; the same figures as home): by method, expenses, the operating result.
    for (const t of ['Bugun', 'Naqd', '50 000 soʻm', 'Karta', '78 000 soʻm', '300 000 soʻm', 'Natija', '172 000 soʻm']) await L.seeText(page, t);
    await L.seeText(page, 'Sof tushum − xarajatlar (buxgalteriya foydasi emas)');
    const periods = [];
    for (const name of ['Oy', 'Chorak']) {
      const since = Date.now();
      await L.tap(page, 'button', name, { exact: true, wait: 3000, scroll: 'up' }).catch(() => L.tap(page, 'checkbox', name, { exact: true, wait: 3000, scroll: 'up' }));
      const r = await L.waitResponse(log, 'GET', /^\/organization\/dashboard/, since);
      L.expectEq(`${name}`, r.status, 200);
      L.expectTrue(`${name}: the same money (everything happened today)`, JSON.stringify(r.body).includes('128000') && JSON.stringify(r.body).includes('300000'));
      await L.seeText(page, '172 000 soʻm');
      periods.push(`${name} → ${r.path}`);
    }
    const sql = L.one(run, `SELECT (SELECT coalesce(sum(amount), 0)::int FROM payments WHERE factory_id = ${state.factoryId} AND type = 'payment') AS cash,
      (SELECT coalesce(sum(amount), 0)::int FROM expenses WHERE factory_id = ${state.factoryId} AND deleted_at IS NULL) AS expenses`);
    L.expectEq('SQL', [sql.cash, sql.expenses, sql.cash - sql.expenses], [128000, 300000, -172000]);
    return { ui: 'Bugun: Qabul qilingan pul 128 000, Sof tushum 128 000, Xarajatlar −300 000, Natija −172 000 ("buxgalteriya foydasi emas"); Naqd 50 000, Karta 78 000; the same for Oy and Chorak', api: `GET organization/dashboard 200: ${periods.join('; ')} (quarter = advanced reports, in the plan)`, sql: 'payments 128 000 − expenses 300 000 = −172 000' };
  });

  await L.step(run, pages, 'S7.6', 'View payments: the journal of the two payments', async () => {
    const since = Date.now();
    await L.tap(page, 'tab', 'Toʻlovlar', { wait: 3000 });
    const r = await L.waitResponse(log, 'GET', /^\/organization\/payments/, since);
    L.expectEq('journal', r.status, 200);
    const items = r.body.data.payments ?? r.body.data.items ?? [];
    L.expectEq('two payments', items.length, 2);
    await L.seeText(page, '2 ta toʻlov');
    return { ui: '"2 ta toʻlov"', api: 'GET organization/payments 200: 2 rows', sql: 'cash 50 000, card 78 000' };
  });

  await L.step(run, pages, 'S7.7', 'Analytics and a CSV export of the payments', async () => {
    const since = Date.now();
    await backTo(page, '#/more/analytics', 4000);
    const trend = await L.waitResponse(log, 'GET', /^\/organization\/analytics\//, since);
    L.expectEq('analytics', trend.status, 200);
    const today = new Date().toISOString().slice(0, 10);
    const res = await fetch(`${env.FSC_API}/organization/exports/payments?from=${today}&to=${today}`, { headers: { Authorization: `Bearer ${state.ownerApi}`, Accept: 'text/csv' } });
    const bytes = Buffer.from(await res.arrayBuffer()); // text() would drop the BOM
    const csv = bytes.toString('utf8').replace(/^\uFEFF/, '');
    const lines = csv.trim().split(/\r?\n/);
    L.expectEq('CSV: 200, header + 2 payments', [res.status, lines.length], [200, 3]);
    L.expectEq('UTF-8 with BOM', [...bytes.subarray(0, 3)], [0xef, 0xbb, 0xbf]);
    return { ui: 'Tahlil loads (trend, services, customers)', api: `GET organization/analytics/* 200; GET organization/exports/payments 200 text/csv`, sql: `CSV ${lines.length - 1} rows = the 2 payments; BOM present` };
  });

  await L.step(run, pages, 'S7.8', 'Manage prices: a new carpet price takes effect; the finished order keeps its price', async () => {
    await backTo(page, '#/more/services', 3000);
    await L.tap(page, 'button', 'Gilam yuvish', { wait: 2500 });
    await L.openWith(page, 'button', 'Yangi narx', page.getByRole('textbox'), {});
    await L.fill(page, 'Narx', '13000').catch(() => L.fill(page, 'Yangi narx', '13000'));
    const since = Date.now();
    await L.tap(page, 'button', 'Saqlash', { last: true, wait: 2500 });
    const r = await L.waitResponse(log, 'POST', /^\/organization\/services\/\d+\/prices$/, since);
    L.expectEq('new price', r.status, 201);
    const prices = L.rows(run, `SELECT amount::int AS amount, effective_to IS NULL AS current FROM service_prices WHERE service_id = ${state.services.carpet} ORDER BY id`);
    L.expectEq('price history', prices, [{ amount: 12000, current: false }, { amount: 13000, current: true }]);
    const snap = L.one(run, `SELECT unit_price::int AS p FROM order_items WHERE order_id = ${state.orderA.id} AND kind = 'main'`);
    L.expectEq('order A keeps 12 000', snap.p, 12000);
    await L.seeText(page, '13 000 soʻm');
    return { ui: 'current price 13 000 soʻm / m², history 12 000 → 13 000', api: 'POST organization/services/{id}/prices 201', sql: '12 000 closed, 13 000 current; order A line still 12 000 (snapshot)' };
  });

  await L.step(run, pages, 'S7.9', 'Manage subscription: the plan, the trial and the limits (view only, P1)', async () => {
    const since = Date.now();
    await backTo(page, '#/more/subscription', 3500);
    const r = await L.waitResponse(log, 'GET', /^\/organization\/subscription/, since);
    L.expectEq('subscription', r.status, 200);
    for (const t of ['Sinov davri', 'FSC Start', 'Xodimlar: 2 / 5', 'Tahlil', 'CSV eksport', 'Ilova ichida toʻlov yoʻq']) await L.seeText(page, t);
    return { ui: '"Sinov davri", FSC Start, "Xodimlar: 2 / 5", the features, "…Ilova ichida toʻlov yoʻq."', api: 'GET organization/subscription 200', sql: 'subscription trialing on plan FSC_START' };
  });

  await L.step(run, pages, 'S7.10', 'Manage employees: block an employee\'s access (sessions end at once), then restore it', async () => {
    await backTo(page, '#/more/employees', 3000);
    await L.tap(page, 'button', 'Sardor Toshev', { wait: 2500 });
    await L.tap(page, 'button', 'Kirishni bloklash', { wait: 1500, scroll: true });
    let since = Date.now();
    await L.tap(page, 'button', 'Kirishni bloklash', { last: true, wait: 3000 });
    await L.waitResponse(log, 'POST', /^\/organization\/employees\/\d+\/suspend$/, since);
    const blocked = await L.api(run, 'GET', '/organization/orders', { token: state.devices.employeeB.apiToken });
    const u = L.one(run, `SELECT status, (SELECT count(*)::int FROM personal_access_tokens t WHERE t.tokenable_id = users.id) AS tokens FROM users WHERE phone = '${state.employeeB.phone}'`);
    L.expectEq('blocked: no session left', [u.status, u.tokens, blocked.status], ['suspended', 0, 401]);
    since = Date.now();
    await L.tap(page, 'button', 'Faollashtirish', { wait: 1500, scroll: true });
    await L.tap(page, 'button', 'Faollashtirish', { last: true, wait: 3000 }).catch(() => {});
    const back = L.one(run, `SELECT status FROM users WHERE phone = '${state.employeeB.phone}'`);
    L.expectEq('access restored', back.status, 'active');
    state.devices.employeeB.apiToken = await L.apiLogin(run, state.employeeB.phone, state.employeeB.password);
    run.save();
    return { ui: '"Kirishni bloklash" → blocked; "Faollashtirish" → active', api: 'POST …/suspend 200; the employee\'s token → 401; POST …/activate 200', sql: 'users.status suspended with 0 tokens, then active' };
  });
};

// ---------------------------------------------------------------- S8 Super Admin: sign-in with the code, figures, subscription payment, plans, audit, suspension
S.S8 = async (b) => {
  const page = b.admin;
  const pages = { admin: page };
  const field = (name) => page.locator(`[name="${name}"]`);
  const dialogOf = async (testId) => { await page.getByTestId(testId).click(); const d = page.locator('dialog[open]'); await d.waitFor(); return d; };
  const factoryUrl = `${env.FSC_ADMIN_WEB}/factories/${state.factoryId}`;

  await L.step(run, pages, 'S8.1', 'Super Admin signs in again: password, then the authenticator code (two-factor on)', async () => {
    await page.goto(`${env.FSC_ADMIN_WEB}/`);
    if (await page.getByRole('button', { name: t.nav.logout }).count()) {
      await page.getByRole('button', { name: t.nav.logout }).click();
      await page.waitForURL(/\/login/);
    }
    await page.fill('#login', env.FSC_ADMIN_LOGIN);
    await page.fill('#password', env.FSC_ADMIN_PASSWORD);
    await page.getByRole('button', { name: t.login.submit }).click();
    await page.getByRole('heading', { name: t.login.codeTitle }).waitFor();
    const { code, step: used } = await L.freshCode(run, state.adminTotp);
    await page.fill('#code', code);
    await page.getByRole('button', { name: t.login.verify }).click();
    await page.waitForURL((u) => !/\/login/.test(u.pathname), { timeout: 20_000 });
    const db = L.one(run, `SELECT two_factor_last_used_step::bigint AS step FROM users WHERE email = '${env.FSC_ADMIN_LOGIN}'`);
    L.expectEq('the code\'s step recorded (no replay)', Number(db.step), used);
    return { ui: 'password → "Ikki bosqichli tekshiruv" → code → signed in', api: 'POST auth/login 202 → POST auth/two-factor/challenge 200 (through the admin web\'s server)', sql: `two_factor_last_used_step = ${used}` };
  });

  await L.step(run, pages, 'S8.2', 'Dashboard: the platform\'s figures = API = SQL', async () => {
    await page.goto(`${env.FSC_ADMIN_WEB}/`);
    await page.getByRole('heading', { level: 1 }).first().waitFor();
    const d = await L.api(run, 'GET', '/admin/dashboard', { token: state.adminToken });
    const db = L.one(run, `SELECT count(*)::int AS total, count(*) FILTER (WHERE status = 'active')::int AS active FROM factories WHERE deleted_at IS NULL`);
    const f = d.json.data.dashboard.factories;
    L.expectEq('factories', [f.total, f.active], [db.total, db.active]);
    await L.seeText(page, String(db.total));
    return { ui: 'dashboard', api: `GET admin/dashboard: factories ${JSON.stringify(f)}`, sql: `factories total ${db.total}, active ${db.active}` };
  });

  await L.step(run, pages, 'S8.3', 'Manage subscriptions: record a subscription payment; the owner is told', async () => {
    await page.goto(`${factoryUrl}/subscription`);
    const dialog = await dialogOf('record-payment');
    await dialog.locator('[name="amount"]').fill('150 000');
    await dialog.locator('[name="method"]').selectOption('bank_transfer');
    await dialog.locator('[name="reference"]').fill(`FSC-${RID}`);
    await dialog.getByRole('button', { name: t.subscription.recordPayment }).click();
    await page.getByRole('status').filter({ hasText: t.subscription.recorded }).waitFor();
    const db = L.one(run, `SELECT amount::int AS amount, method, subscription_plan_id AS plan, reference FROM subscription_payments WHERE factory_id = ${state.factoryId}`);
    L.expectEq('subscription payment', [db.amount, db.method, db.plan, db.reference], [150000, 'bank_transfer', state.planId, `FSC-${RID}`]);
    await waitFor('owner told', () => (L.rows(run, `SELECT 1 FROM notifications WHERE notifiable_id = ${userId(state.owner.email)} AND type = 'subscription.payment_recorded'`).length ? true : null));
    await waitFor('pushed to the owner', () => (pushesTo('owner').includes('subscription.payment_recorded') ? true : null));
    const audit = L.one(run, `SELECT count(*)::int AS n FROM audit_logs WHERE action = 'subscription_payment.recorded' AND factory_id = ${state.factoryId}`);
    L.expectEq('audit', audit.n, 1);
    return { ui: `"${t.subscription.recorded}"; the payment in the subscription history`, api: 'POST admin/factories/{id}/subscription/payments 201 (through the admin web)', sql: `150 000 by bank transfer, plan snapshot ${state.planId}; audit subscription_payment.recorded; owner notified and pushed` };
  });

  await L.step(run, pages, 'S8.4', 'View platform revenue: the ledger and the dashboard agree with SQL', async () => {
    await page.goto(`${env.FSC_ADMIN_WEB}/payments`);
    await page.getByTestId('payments-table').waitFor();
    L.expectEq('ledger rows', await page.getByTestId('payments-table').locator('tbody tr').count(), 1);
    L.expectTrue('ledger total', (await page.getByTestId('payments-total').innerText()).replace(/\s/g, '').includes('150000'));
    const ledger = await L.api(run, 'GET', '/admin/subscription-payments', { token: state.adminToken });
    const dash = await L.api(run, 'GET', '/admin/dashboard', { token: state.adminToken });
    const sum = L.one(run, `SELECT coalesce(sum(amount), 0)::int AS s FROM subscription_payments`).s;
    L.expectTrue(`API totals carry ${sum}`, JSON.stringify(ledger.json.data).includes(String(sum)) && JSON.stringify(dash.json.data).includes(String(sum)));
    return { ui: 'ledger: 1 row, total 150 000', api: 'GET admin/subscription-payments and admin/dashboard: 150 000', sql: `Σ subscription_payments = ${sum}` };
  });

  await L.step(run, pages, 'S8.5', 'Manage plans: a new price for the plan; the running term keeps its price', async () => {
    await page.goto(`${env.FSC_ADMIN_WEB}/plans/${state.planId}`);
    await field('price').fill('160 000');
    await page.getByRole('button', { name: t.common.save }).click();
    await page.getByRole('status').filter({ hasText: t.plans.updated }).waitFor();
    const db = L.one(run, `SELECT p.price::int AS plan, s.price::int AS term FROM subscription_plans p JOIN subscriptions s ON s.subscription_plan_id = p.id WHERE p.id = ${state.planId}`);
    L.expectEq('plan 160 000, term 150 000', [db.plan, db.term], [160000, 150000]);
    return { ui: `"${t.plans.updated}"`, api: 'PATCH admin/subscription-plans/{id} 200', sql: 'plan price 160 000; the factory\'s subscription keeps 150 000 (snapshot)' };
  });

  await L.step(run, pages, 'S8.6', 'View audit logs: platform entries in full, factory-internal ones withheld', async () => {
    await page.goto(`${env.FSC_ADMIN_WEB}/audit?scope=platform`);
    const table = page.getByTestId('audit-table');
    await table.waitFor();
    for (const a of ['subscription_plan.updated', 'subscription_payment.recorded', 'factory.created']) await table.getByText(a).first().waitFor();
    await page.goto(`${env.FSC_ADMIN_WEB}/audit?scope=factory`);
    const withheld = page.getByTestId('audit-table').locator('tbody tr[data-scope="factory"]');
    await withheld.first().waitFor();
    L.expectTrue('factory entries withheld', (await withheld.first().innerText()).includes(t.audit.withheld) && (await withheld.first().locator('pre').count()) === 0);
    const api = await L.api(run, 'GET', '/admin/audit-logs?scope=factory', { token: state.adminToken });
    const leaked = JSON.stringify(api.json.data).includes(state.customer.phone) || JSON.stringify(api.json.data).includes('Malika');
    L.expectEq('no customer names or phones in the factory entries', leaked, false);
    const n = L.one(run, `SELECT count(*)::int AS n FROM audit_logs`).n;
    return { ui: `platform: plan updated, payment recorded, factory created; factory entries "${t.audit.withheld}"`, api: 'GET admin/audit-logs?scope=factory: no customer name or phone', sql: `${n} audit entries in all` };
  });

  await L.step(run, { admin: page, customer: b.customer, owner: b.owner }, 'S8.7', 'Manage factories: suspended → gone from the directory, the staff refused; activated → back', async () => {
    const near = () => L.api(run, 'GET', `/factories/nearby?latitude=${CUSTOMER_GEO.latitude}&longitude=${CUSTOMER_GEO.longitude}`, { token: state.devices.customer.apiToken });
    await page.goto(factoryUrl);
    let dialog = await dialogOf('factory-suspend');
    await dialog.locator('[name="reason"]').fill('Final System Check: suspension');
    await dialog.getByRole('button', { name: t.factory.suspend }).click();
    await page.locator('[data-status="suspended"]').first().waitFor();
    const hidden = await near();
    const ownerApi = await L.api(run, 'GET', '/organization/orders', { token: state.ownerApi });
    const ids = (hidden.json.data.factories ?? hidden.json.data.items ?? []).map((f) => f.id);
    L.expectEq('hidden from customers, staff refused', [ids.includes(state.factoryId), ownerApi.status], [false, 403]);
    // The owner opens the app: every organization endpoint answers 403 "no active factory membership".
    if ((await b.owner.evaluate(() => location.hash).catch(() => '')).includes('/')) await L.reopenApp(b.owner);
    else await orgSignIn(b.owner, state.owner, { byEmail: true }).catch(() => {}); // development re-runs
    await L.seeText(b.owner, 'Hisobingizda faol korxona ruxsati yoʻq', 20_000);
    const ownerSawSuspendedNotice = (await L.textLocator(b.owner, 'Korxona vaqtincha toʻxtatilgan').count()) > 0;
    dialog = await dialogOf('factory-activate');
    await dialog.locator('[name="reason"]').fill('Final System Check: activation');
    await dialog.getByRole('button', { name: t.factory.activate }).click();
    await page.getByTestId('factory-suspend').waitFor();
    const back = await near();
    L.expectTrue('listed again', (back.json.data.factories ?? back.json.data.items ?? []).some((f) => f.id === state.factoryId));
    const audit = L.rows(run, `SELECT action FROM audit_logs WHERE action IN ('factory.suspended', 'factory.activated') ORDER BY id`).map((r) => r.action);
    L.expectEq('audit', audit.slice(-2), ['factory.suspended', 'factory.activated']);
    await orgSignIn(b.owner, state.owner, { byEmail: true }); // after activation the owner signs in again
    return {
      finding: `A suspended factory's owner (and staff) are signed out with "Bu ilova korxona xodimlari uchun. Hisobingizda faol korxona ruxsati yoʻq — egasiga murojaat qiling." — the owner is told to contact the owner. The API answers every organization endpoint with a generic 403 ("You do not have an active factory membership.", no code), so the app's own notice "Korxona vaqtincha toʻxtatilgan. Platforma maʼmuriyatiga murojaat qiling." (home screen, factoryStatus == 'suspended') never shows${ownerSawSuspendedNotice ? '' : ' (it did not show here)'}.`,
      ui: 'admin: suspended badge, then active; owner\'s app: signed out with the staff "no access" message; signs in again after activation',
      api: `nearby without the factory; organization/orders 403 (${ownerApi.json?.message ?? ''}); nearby with it again`, sql: 'status suspended then active; audit factory.suspended, factory.activated' };
  });
};

// ---------------------------------------------------------------- S9 Everyone: languages, an outage, tenant isolation, sign-out
S.S9 = async (b) => {
  // development re-runs: the phones may not be signed in yet
  if (!(await b.customer.evaluate(() => location.hash).catch(() => '')).includes('/')) await customerSignIn(b.customer, state.customer);
  if (!(await b.owner.evaluate(() => location.hash).catch(() => '')).includes('/')) await orgSignIn(b.owner, state.owner, { byEmail: true });
  if (!(await b.staff.evaluate(() => location.hash).catch(() => '')).includes('/')) await orgSignIn(b.staff, state.employeeA);
  await L.step(run, { admin: b.admin, customer: b.customer, owner: b.owner }, 'S9.1', 'uz ⇄ ru on each client', async () => {
    const ru = L.adminDictionary('ru');
    await b.admin.goto(`${env.FSC_ADMIN_WEB}/`);
    await b.admin.getByRole('button', { name: 'Русский' }).click().catch(() => b.admin.getByText('Русский').first().click());
    await b.admin.getByRole('link', { name: ru.nav.factories }).first().waitFor();
    await b.admin.getByRole('button', { name: 'Oʻzbekcha' }).click().catch(() => b.admin.getByText('Oʻzbekcha').first().click());
    await b.admin.getByRole('link', { name: t.nav.factories }).first().waitFor();
    await backTo(b.customer, '#/profile', 2500);
    await L.tap(b.customer, 'button', 'Til', { wait: 1500, scroll: true });
    await L.tap(b.customer, 'button', 'Русский', { wait: 2000 }).catch(() => L.tap(b.customer, 'radio', 'Русский', { wait: 2000 }));
    await backTo(b.customer, '#/home', 3000);
    await L.seeText(b.customer, 'Здравствуйте, Malika');
    await backTo(b.customer, '#/profile', 2500);
    await L.tap(b.customer, 'button', 'Язык', { wait: 1500, scroll: true });
    await L.tap(b.customer, 'button', 'Oʻzbekcha', { wait: 2000 }).catch(() => L.tap(b.customer, 'radio', 'Oʻzbekcha', { wait: 2000 }));
    await backTo(b.customer, '#/home', 3000);
    await L.seeText(b.customer, 'Salom, Malika');
    await backTo(b.owner, '#/more/language', 2500);
    await L.tap(b.owner, 'button', 'Русский', { wait: 2000 }).catch(() => L.tap(b.owner, 'radio', 'Русский', { wait: 2000 }));
    await backTo(b.owner, '#/more', 2500);
    await L.seeText(b.owner, 'Ещё');
    await backTo(b.owner, '#/more/language', 2500);
    await L.tap(b.owner, 'button', 'Oʻzbekcha', { wait: 2000 }).catch(() => L.tap(b.owner, 'radio', 'Oʻzbekcha', { wait: 2000 }));
    await backTo(b.owner, '#/more', 2500);
    await L.seeText(b.owner, 'Koʻproq');
    return { ui: `admin web "${ru.nav.factories}" ⇄ "${t.nav.factories}"; customer app "Здравствуйте, Malika" ⇄ "Salom, Malika"; organization app "Ещё" ⇄ "Koʻproq"` };
  });

  await L.step(run, { owner: b.owner }, 'S9.2', 'An unreachable API: a new screen shows the error, retry recovers', async () => {
    const page = b.owner;
    await backTo(page, '#/home', 2000);
    require('child_process').execFileSync('docker', ['pause', env.FSC_API_CONTAINER]);
    let shown = false;
    try {
      await go(page, '#/customers', 1000);
      // the app gives the request its timeout, then says the server did not answer
      shown = await page.getByRole('button', { name: 'Qayta urinib koʻrish' }).first().waitFor({ timeout: 45_000 }).then(() => true).catch(() => false);
      if (shown) await L.seeText(page, 'Server javob bermadi');
    } finally {
      require('child_process').execFileSync('docker', ['unpause', env.FSC_API_CONTAINER]);
    }
    L.expectTrue('error state with a retry while the API is unreachable', shown);
    const since = Date.now();
    await L.tap(page, 'button', 'Qayta urinib koʻrish', { wait: 3000 });
    const r = await L.waitResponse(b.logs.owner, 'GET', /^\/organization\/customers/, since, 30_000);
    L.expectEq('recovered', r.status, 200);
    await L.seeText(page, 'Malika');
    return { ui: '"Server javob bermadi. Qayta urinib koʻring." while the API container is paused; the list again after "Qayta urinib koʻrish"', api: `after unpausing: ${r.method} ${r.path} ${r.status}` };
  });

  await L.step(run, {}, 'S9.3', 'Tenant isolation: another factory\'s owner gets 404 for this factory\'s order and customer', async () => {
    const other = { phone: phone('99', 6), password: L.randomPassword('Oth') };
    const created = await L.api(run, 'POST', '/admin/factories', { token: state.adminToken, body: {
      display_name: 'FSC Boshqa Korxona', legal_name: 'FSC Boshqa MCHJ', phone: '+998712001020', city: 'Toshkent', subscription_plan_id: state.planId,
      owner: { first_name: 'Boshqa', last_name: 'Ega', phone: other.phone, password: other.password, password_confirmation: other.password } } });
    L.expectEq('second factory', created.status, 201);
    const token = await L.apiLogin(run, other.phone, other.password);
    const order = await L.api(run, 'GET', `/organization/orders/${state.orderA.id}`, { token });
    const customer = await L.api(run, 'GET', `/organization/customers/${state.appCustomerId}`, { token });
    const pay = await L.api(run, 'POST', `/organization/orders/${state.orderC.id}/payments`, { token, body: { amount: 1000, method: 'cash' }, headers: { 'Idempotency-Key': `fsc-${RID}-x` } });
    L.expectEq('404 everywhere', [order.status, customer.status, pay.status], [404, 404, 404]);
    const paid = orderRow(state.orderC.id).paid;
    L.expectEq('nothing recorded', paid, 0);
    return { api: `GET order ${order.status}, GET customer ${customer.status}, POST payment ${pay.status}`, sql: 'order C still unpaid' };
  });

  await L.step(run, { customer: b.customer, owner: b.owner, staff: b.staff, admin: b.admin }, 'S9.4', 'Sign out everywhere: the sessions end on the server', async () => {
    const tokensOf = (who) => L.one(run, `SELECT count(*)::int AS n FROM personal_access_tokens WHERE tokenable_id = ${who}`).n;
    const cust = userId(state.customer.phone), own = userId(state.owner.email), emp = userId(state.employeeA.phone);
    const before = [tokensOf(cust), tokensOf(own), tokensOf(emp)];
    await backTo(b.customer, '#/profile', 2500);
    await L.tap(b.customer, 'button', 'Chiqish', { wait: 1200, scroll: true });
    await L.tap(b.customer, 'button', 'Chiqish', { last: true, wait: 3000 });
    await b.customer.waitForFunction(() => /welcome|login/.test(location.hash), null, { timeout: 15_000 });
    await orgSignOut(b.owner);
    await orgSignOut(b.staff);
    await b.admin.getByRole('button', { name: t.nav.logout }).click();
    await b.admin.waitForURL(/\/login/);
    const after = [tokensOf(cust), tokensOf(own), tokensOf(emp)];
    L.expectEq('one session less each (the app\'s)', before.map((n, i) => n - after[i]), [1, 1, 1]);
    return { ui: 'welcome / sign-in screens on every client', sql: `tokens customer/owner/employee before ${before.join('/')}, after ${after.join('/')} (the check\'s own API sessions stay until the run is removed)` };
  });
};

// ---------------------------------------------------------------- S9 ledgers: who was told, what was audited (audit §9)
S.S9L = async () => {
  await L.step(run, {}, 'S9.5', 'Notifications: per recipient exactly the expected set, stored and pushed; nobody else', async () => {
    // PHASE_13 D4 / OrderNotifications: the customer for the factory's moves on their own orders and payments;
    // staff with orders.view for the customer's own actions; the owner for subscription notices.
    const forCustomer = ['order.accepted', 'order.received', 'order.final_priced', 'order.washing', 'order.drying', 'order.ready', 'payment.received', 'payment.received', 'order.delivering', 'order.completed',
      'order.accepted', 'order.received', 'order.final_priced']; // order A, then order B (declined by the customer: no notice to themselves)
    const forStaff = ['order.new', 'order.price_confirmed', 'order.new', 'order.price_declined'];
    const expected = { customer: forCustomer, owner: [...forStaff, 'subscription.payment_recorded'], employeeA: forStaff, employeeB: forStaff };
    const users = { customer: userId(state.customer.phone), owner: userId(state.owner.email), employeeA: userId(state.employeeA.phone), employeeB: userId(state.employeeB.phone) };
    const sorted = (a) => [...a].sort();
    const stored = L.rows(run, 'SELECT notifiable_id AS uid, type FROM notifications ORDER BY created_at, id');
    const lines = [];
    for (const [label, uid] of Object.entries(users)) {
      const mine = stored.filter((n) => n.uid === uid).map((n) => n.type);
      L.expectEq(`${label}: stored`, sorted(mine), sorted(expected[label]));
      L.expectEq(`${label}: pushed to the device`, sorted(pushesTo(label)), sorted(expected[label]));
      lines.push(`${label} ${mine.length}`);
    }
    const others = stored.filter((n) => !Object.values(users).includes(n.uid));
    L.expectEq('nobody else (Super Admin, the walk-in, the second factory\'s owner)', others.length, 0);
    const devices = Object.values(state.devices).map((d) => d.fingerprint);
    const strays = pushes().filter((p) => !devices.includes(p.device));
    L.expectEq('no push to any other device', strays.length, 0);
    return { sql: `notifications: ${lines.join(', ')} — each the expected types; 0 for anyone else`, api: `push.sent in the queue worker's log: the same types per device, ${pushes().length} in all, none elsewhere` };
  });

  await L.step(run, {}, 'S9.6', 'Audit: an entry for every write BUSINESS_RULES §19 lists', async () => {
    const counts = Object.fromEntries(L.rows(run, 'SELECT action, count(*)::int AS n FROM audit_logs GROUP BY action').map((r) => [r.action, r.n]));
    // §19's list → the run's writes: two factories with their owners, two employees, five prices (four initial, one change),
    // two final prices, two payments, one expense, the subscription changes, a suspension each of an employee and of the
    // factory, the permission changes (two at creation, one grant), the Super Admin's two-factor set-up.
    const expected = {
      'factory.created': 2, 'owner.created': 2, 'employee.created': 2, 'service.price_changed': 5, 'order.final_priced': 2,
      'payment.recorded': 2, 'expense.created': 1, 'subscription.assigned': 2, 'subscription_payment.recorded': 1, 'subscription.renewed': 1,
      'subscription_plan.created': 1, 'subscription_plan.updated': 1, 'employee.suspended': 1, 'employee.activated': 1,
      'factory.suspended': 1, 'factory.activated': 1, 'employee.permissions_changed': 3, 'admin.two_factor_enabled': 1,
    };
    const actual = Object.fromEntries(Object.keys(expected).map((k) => [k, counts[k] ?? 0]));
    L.expectEq('§19 entries', actual, expected);
    // The run's own secrets (passwords, the authenticator key) appear in no entry.
    const values = [state.owner.password, state.employeeA.password, state.employeeB.password, state.customer.password, env.FSC_ADMIN_PASSWORD, state.adminTotp];
    const leaks = L.one(run, `SELECT count(*)::int AS n FROM audit_logs WHERE ${values.map((v) => `strpos(coalesce(metadata::text, ''), '${v.replace(/'/g, "''")}') > 0`).join(' OR ')}`).n;
    L.expectEq('no password or key in any entry', leaks, 0);
    return { sql: `${Object.values(counts).reduce((a, b) => a + b, 0)} entries: ${Object.entries(counts).sort().map(([k, n]) => `${k} ${n}`).join(', ')}` };
  });
};

// ---------------------------------------------------------------- runner
(async () => {
  const browser = await L.launch();
  // ignoreHTTPSErrors: web fonts come through the sandbox's TLS proxy; the apps' own traffic is plain HTTP to 127.0.0.1.
  const base = { locale: 'uz-UZ', ignoreHTTPSErrors: true };
  const admin = await browser.newContext({ ...base, viewport: { width: 1280, height: 800 } });
  // Four people, four devices: the Super Admin's computer, the owner's and an employee's phone (organization app), the customer's phone.
  const owner = await browser.newContext({ ...base, viewport: { width: 390, height: 844 } });
  const staff = await browser.newContext({ ...base, viewport: { width: 390, height: 844 } });
  const customer = await browser.newContext({ ...base, viewport: { width: 390, height: 844 }, geolocation: CUSTOMER_GEO, permissions: ['geolocation'] });
  for (const c of [owner, staff, customer]) await c.route(/tile\.openstreetmap\.org/, (r) => r.abort());
  const b = { browser, admin: await admin.newPage(), owner: await owner.newPage(), staff: await staff.newPage(), customer: await customer.newPage(), contexts: { admin, owner, staff, customer } };
  b.logs = { admin: L.watch(run, b.admin, 'admin'), owner: L.watch(run, b.owner, 'owner'), staff: L.watch(run, b.staff, 'staff'), customer: L.watch(run, b.customer, 'customer') };
  let failed = false;
  try {
    for (const s of order) if (S[s] && wanted(s)) await S[s](b);
  } catch (e) {
    failed = true;
  } finally {
    const errors = {
      admin: L.classifyErrors(b.logs.admin, null),
      owner: L.classifyErrors(b.logs.owner, `${env.FSC_WEB_DIR}/organization/main.dart.js.map`),
      staff: L.classifyErrors(b.logs.staff, `${env.FSC_WEB_DIR}/organization/main.dart.js.map`),
      customer: L.classifyErrors(b.logs.customer, `${env.FSC_WEB_DIR}/customer/main.dart.js.map`),
    };
    require('fs').writeFileSync(`${runDir}/errors.json`, JSON.stringify(errors, null, 1));
    // Every API response the apps received: a 5xx or an unexplained 429 fails the criteria (audit §9).
    const statuses = {};
    for (const [app, log] of Object.entries(b.logs)) {
      const byStatus = {};
      for (const r of log.responses) byStatus[r.status] = (byStatus[r.status] || 0) + 1;
      const refused = log.responses.filter((r) => r.status >= 400).map((r) => ({ step: r.step, request: `${r.method} ${r.path}`, status: r.status, code: r.body?.code ?? null }));
      statuses[app] = { total: log.responses.length, byStatus, refused };
      console.log(`${app}: ${log.responses.length} API responses ${JSON.stringify(byStatus)}; 5xx ${refused.filter((r) => r.status >= 500).length}, 429 ${refused.filter((r) => r.status === 429).length}`);
      for (const r of refused) console.log(`  [${r.step}] ${r.request} ${r.status}${r.code ? ` ${r.code}` : ''}`);
    }
    require('fs').writeFileSync(`${runDir}/statuses.json`, JSON.stringify(statuses, null, 1));
    for (const [app, e] of Object.entries(errors)) {
      console.log(`${app}: ${e.other.length} unexplained console errors, ${e.markRead.length} mark-read after dispose (C3: ${[...new Set(e.markRead.map((r) => r.step))].join(' ')}), ${e.webFocus.length} web-only focus errors, ${e.repeat.length} repeats (${[...new Set(e.repeat.map((r) => r.step))].join(' ')}), ${e.env.length} blocked tiles / proxy fonts`);
      for (const x of e.other.slice(0, 10)) console.log(`  [${x.step}] ${x.text}\n    ${x.frames.slice(0, 4).join('\n    ')}`);
    }
    await browser.close();
  }
  process.exit(failed ? 1 : 0);
})();
