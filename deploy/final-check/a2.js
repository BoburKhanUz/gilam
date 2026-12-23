// Final System Check A2 — the A1 chain as API calls through the production stack's Caddy TLS
// edge (FINAL_SYSTEM_CHECK_AUDIT.md §7–§9; results in FINAL_SYSTEM_CHECK.md §4), on the stack
// `KEEP=1 deploy/ci/smoke-test.sh` left.
//   a2-run.sh journey <smoke work dir>   (node a2.js <run dir> <smoke work dir>)
// The smoke test's env file and Caddy's root certificate are read from <smoke work dir>;
// nothing from them is printed. SQL goes through the stack's ops container (database carpet).
const L = require('./fsc-lib');
const fs = require('fs');
const path = require('path');
const https = require('https');
const crypto = require('crypto');
const { execFileSync, spawnSync } = require('child_process');

const [runDir, work] = process.argv.slice(2);
if (!runDir || !work) { console.error('usage: node a2.js <run dir> <smoke work dir>'); process.exit(2); }
fs.mkdirSync(path.join(runDir, 'shots'), { recursive: true });
const smoke = Object.fromEntries(fs.readFileSync(path.join(work, 'env'), 'utf8').trim().split('\n')
  .map((l) => [l.slice(0, l.indexOf('=')), l.slice(l.indexOf('=') + 1)]));
const ca = fs.readFileSync(path.join(work, 'caddy-root.crt'));
const HOST = smoke.API_DOMAIN;
const statePath = path.join(runDir, 'state.json');
const state = fs.existsSync(statePath) ? JSON.parse(fs.readFileSync(statePath, 'utf8')) : {};
const run = { runDir, state, env: {}, save: () => fs.writeFileSync(statePath, JSON.stringify(state, null, 1), { mode: 0o600 }) };
const RID = String(Math.floor(Date.now() / 1000));
const phone = (prefix, n) => `+998${prefix}${String((Number(RID) + n) % 10_000_000).padStart(7, '0')}`;
const FACTORY = { lat: 41.311151, lng: 69.279737 };
const GEO = { latitude: 41.3155, longitude: 69.2858 };
const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tashkent' }).format(new Date());

// ---------- the stack (Compose project carpet-smoke only) ----------
const container = (service) => {
  const id = execFileSync('docker', ['ps', '-q', '--filter', 'label=com.docker.compose.project=carpet-smoke',
    '--filter', `label=com.docker.compose.service=${service}`], { encoding: 'utf8' }).trim().split('\n')[0];
  if (!id) throw new Error(`no ${service} container in carpet-smoke`);
  return id;
};
const C = Object.fromEntries(['ops', 'queue', 'app', 'scheduler', 'nginx'].map((s) => [s, container(s)]));
const sql = (q) => execFileSync('docker', ['exec', C.ops, 'psql', '--no-psqlrc', '-d', 'carpet', '-v', 'ON_ERROR_STOP=1', '-qAt', '-c', q], { encoding: 'utf8' }).trim();
const rows = (q) => JSON.parse(sql(`SELECT coalesce(json_agg(t), '[]'::json) FROM (${q}) t`));
const one = (q) => rows(q)[0] ?? null;
const sessions = () => Number(execFileSync('docker', ['exec', C.ops, 'psql', '--no-psqlrc', '-d', 'postgres', '-qAt', '-c',
  "SELECT sessions FROM pg_stat_database WHERE datname = 'carpet'"], { encoding: 'utf8' }).trim());

// ---------- HTTPS through Caddy (api.carpet.test → 127.0.0.1:443, Caddy's local CA) ----------
const agent = new https.Agent({ keepAlive: true, ca,
  lookup: (host, opts, cb) => (opts && opts.all ? cb(null, [{ address: '127.0.0.1', family: 4 }]) : cb(null, '127.0.0.1', 4)) });
const stats = { count: 0, byStatus: {}, server: [] };
function api(method, p, { token, body, headers = {}, form = null } = {}) {
  return new Promise((resolve, reject) => {
    const h = { Accept: 'application/json', 'Accept-Language': 'uz', ...headers };
    if (token) h.Authorization = `Bearer ${token}`;
    let payload = null;
    if (form) {
      const boundary = `----fsc${crypto.randomBytes(8).toString('hex')}`;
      const parts = [];
      for (const [k, v] of Object.entries(form)) {
        if (v && v.file) {
          parts.push(Buffer.from(`--${boundary}\r\nContent-Disposition: form-data; name="${k}"; filename="${v.name}"\r\nContent-Type: ${v.type}\r\n\r\n`), fs.readFileSync(v.file), Buffer.from('\r\n'));
        } else {
          parts.push(Buffer.from(`--${boundary}\r\nContent-Disposition: form-data; name="${k}"\r\n\r\n${v}\r\n`));
        }
      }
      parts.push(Buffer.from(`--${boundary}--\r\n`));
      payload = Buffer.concat(parts);
      h['Content-Type'] = `multipart/form-data; boundary=${boundary}`;
    } else if (body !== undefined) {
      payload = Buffer.from(JSON.stringify(body));
      h['Content-Type'] = 'application/json';
    }
    if (payload) h['Content-Length'] = payload.length;
    const req = https.request({ host: HOST, servername: HOST, port: 443, method, path: `/api/v1${p}`, headers: h, agent }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => {
        const buf = Buffer.concat(chunks);
        let json = null;
        try { json = JSON.parse(buf.toString('utf8')); } catch { /* CSV or empty */ }
        stats.count++;
        stats.byStatus[res.statusCode] = (stats.byStatus[res.statusCode] || 0) + 1;
        if (res.statusCode >= 500 || res.statusCode === 429) stats.server.push({ step: current, request: `${method} ${p}`, status: res.statusCode });
        resolve({ status: res.statusCode, headers: res.headers, json, buf });
      });
    });
    req.on('error', reject);
    req.setTimeout(30_000, () => req.destroy(new Error(`timeout ${method} ${p}`)));
    if (payload) req.write(payload);
    req.end();
  });
}
let current = null;
const key = () => `fsc-a2-${crypto.randomBytes(8).toString('hex')}`;
async function login(loginId, password) {
  const r = await api('POST', '/auth/login', { body: { login: loginId, password, device_name: 'FSC A2' } });
  if (r.status !== 200) throw new Error(`login ${r.status} ${JSON.stringify(r.json)?.slice(0, 200)}`);
  return r.json.data.token.access_token;
}
async function adminLogin() {
  const r = await api('POST', '/auth/login', { body: { login: smoke.SUPER_ADMIN_EMAIL, password: smoke.SUPER_ADMIN_PASSWORD, device_name: 'FSC A2' } });
  L.expectEq('password step', r.status, 202);
  const { code, step } = await L.freshCode(run, state.adminTotp);
  const c = await api('POST', '/auth/two-factor/challenge', { body: { challenge: r.json.data.two_factor.challenge, code } });
  L.expectEq('code step', c.status, 200);
  return { token: c.json.data.token.access_token, step };
}
async function step(id, title, fn) {
  current = id;
  return L.step(run, {}, id, title, fn);
}

// ---------- notifications: stored rows and the queue worker's push log ----------
function pushes() {
  const out = spawnSync('docker', ['logs', C.queue], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
  return `${out.stdout}\n${out.stderr}`.split('\n').filter((l) => l.startsWith('{') && l.includes('"push.sent"')).map((l) => {
    try { return JSON.parse(l).context; } catch { return null; }
  }).filter(Boolean);
}
const pushesTo = (label) => pushes().filter((p) => p.device === state.devices?.[label]).map((p) => p.type);
async function registerDevice(label, token) {
  const deviceToken = `fsc-a2-${RID}-${label}-${crypto.randomBytes(8).toString('hex')}`;
  const r = await api('POST', '/devices', { token, body: { token: deviceToken, platform: 'android', locale: 'uz' } });
  L.expectTrue(`device for ${label} (${r.status})`, r.status === 201 || r.status === 200);
  state.devices = state.devices || {};
  state.devices[label] = crypto.createHash('sha256').update(deviceToken).digest('hex').slice(0, 12);
  run.save();
}
async function waitFor(what, fn, timeout = 30_000) {
  const until = Date.now() + timeout;
  let last;
  while (Date.now() < until) {
    last = await fn();
    if (last) return last;
    await new Promise((ok) => setTimeout(ok, 500));
  }
  throw new Error(`timed out: ${what} (last ${JSON.stringify(last)})`);
}
const userId = (x) => one(`SELECT id FROM users WHERE phone = '${x}' OR email = '${x}'`).id;
const customerTypes = () => rows(`SELECT type FROM notifications WHERE notifiable_id = ${userId(state.customer.phone)} ORDER BY created_at, id`).map((n) => n.type);
const staffNotified = (type, orderId) => rows(`SELECT notifiable_id AS uid FROM notifications WHERE type = '${type}' AND (data->>'order_id')::int = ${orderId} ORDER BY notifiable_id`).map((r) => r.uid);
const orderRow = (id) => one(`SELECT status, estimated_total::int AS est, final_total::int AS final_total, final_priced_at IS NOT NULL AS priced, paid_amount::int AS paid, remaining_amount::int AS remaining,
  (SELECT string_agg(to_status, ',' ORDER BY id) FROM order_status_histories h WHERE h.order_id = o.id) AS history FROM orders o WHERE o.id = ${id}`);
const haversineKm = (a, b) => {
  const r = (d) => (d * Math.PI) / 180;
  const h = Math.sin(r(b.lat - a.lat) / 2) ** 2 + Math.cos(r(a.lat)) * Math.cos(r(b.lat)) * Math.sin(r(b.lng - a.lng) / 2) ** 2;
  return 2 * 6371.0088 * Math.asin(Math.sqrt(h));
};

(async () => {
  // The smoke test signed the Super Admin in seconds ago, and a sign-in is limited to 5 a minute
  // per account and address (auth-login): start once that minute is over.
  await new Promise((ok) => setTimeout(ok, 65_000));
  const startedAt = new Date();
  let failed = false;
  try {
    // ------------------------------------------------ S0 Super Admin
    await step('S0.1', 'Super Admin signs in with the password over TLS; two-factor is required before anything else', async () => {
      const before = one(`SELECT count(*)::int AS n, bool_and(two_factor_confirmed_at IS NULL) AS off FROM users WHERE role = 'super_admin'`);
      L.expectEq('one Super Admin, two-factor off (production seed)', before, { n: 1, off: true });
      const token = await login(smoke.SUPER_ADMIN_EMAIL, smoke.SUPER_ADMIN_PASSWORD);
      const d = await api('GET', '/admin/dashboard', { token });
      const s = await api('GET', '/auth/two-factor', { token });
      L.expectEq('refused until set up', [d.status, d.json.code, s.json.data.two_factor.required, s.json.data.two_factor.enabled], [403, 'two_factor_setup_required', true, false]);
      state.adminSetupToken = token;
      run.save();
      return { api: 'POST auth/login 200; GET admin/dashboard 403 two_factor_setup_required; GET auth/two-factor required, off', sql: '1 Super Admin, two_factor_confirmed_at NULL' };
    });

    await step('S0.2', 'Two-factor set-up: key, first code, ten recovery codes; sign-in is then password + code', async () => {
      const token = state.adminSetupToken;
      const start = await api('POST', '/auth/two-factor', { token, body: { password: smoke.SUPER_ADMIN_PASSWORD } });
      L.expectEq('set-up started', start.status, 200);
      const secret = start.json.data.setup.secret;
      L.expectTrue('base32 key and otpauth URL', /^[A-Z2-7]{32}$/.test(secret) && start.json.data.setup.otpauth_url.startsWith('otpauth://totp/'));
      state.adminTotp = secret;
      run.save();
      const { code } = await L.freshCode(run, secret);
      const confirm = await api('POST', '/auth/two-factor/confirm', { token, body: { code } });
      L.expectEq('confirmed with 10 recovery codes', [confirm.status, confirm.json.data.recovery_codes.length], [200, 10]);
      state.adminRecovery = confirm.json.data.recovery_codes.slice(0, 1);
      run.save();
      const { token: admin } = await adminLogin();
      state.adminToken = admin;
      run.save();
      const d = await api('GET', '/admin/dashboard', { token: admin });
      L.expectEq('admin API after sign-in with the code', d.status, 200);
      // A recovery code signs in once.
      const r1 = await api('POST', '/auth/login', { body: { login: smoke.SUPER_ADMIN_EMAIL, password: smoke.SUPER_ADMIN_PASSWORD, device_name: 'FSC A2 recovery' } });
      L.expectEq('password step', r1.status, 202);
      const ok = await api('POST', '/auth/two-factor/challenge', { body: { challenge: r1.json.data.two_factor.challenge, recovery_code: state.adminRecovery[0] } });
      const r2 = await api('POST', '/auth/login', { body: { login: smoke.SUPER_ADMIN_EMAIL, password: smoke.SUPER_ADMIN_PASSWORD, device_name: 'FSC A2 recovery' } });
      L.expectEq('password step', r2.status, 202);
      const again = await api('POST', '/auth/two-factor/challenge', { body: { challenge: r2.json.data.two_factor.challenge, recovery_code: state.adminRecovery[0] } });
      L.expectEq('recovery code: once, then refused', [ok.status, again.status], [200, 422]);
      const db = one(`SELECT two_factor_confirmed_at IS NOT NULL AS on, (SELECT count(*)::int FROM audit_logs a WHERE a.action = 'admin.two_factor_enabled' AND a.actor_id = u.id) AS audit FROM users u WHERE u.email = '${smoke.SUPER_ADMIN_EMAIL}'`);
      L.expectEq('two-factor on + audit', db, { on: true, audit: 1 });
      const old = await api('GET', '/auth/me', { token });
      return { api: `POST auth/two-factor 200 (key), POST auth/two-factor/confirm 200 (10 codes); sign-in 202 → challenge 200; GET admin/dashboard 200; a recovery code 200 once, then 422; the set-up session after confirming: GET auth/me ${old.status}`,
        sql: 'two_factor_confirmed_at set; audit admin.two_factor_enabled' };
    });

    await step('S0.3', 'Dashboard of an empty platform', async () => {
      const d = await api('GET', '/admin/dashboard', { token: state.adminToken });
      const db = one('SELECT (SELECT count(*)::int FROM factories) AS factories, (SELECT count(*)::int FROM subscription_payments) AS payments');
      L.expectEq('nothing yet', [d.status, d.json.data.dashboard.factories.total, db.factories, db.payments], [200, 0, 0, 0]);
      return { api: 'GET admin/dashboard 200, factories.total 0', sql: '0 factories, 0 subscription payments' };
    });

    await step('S0.4', 'Create a plan with a 14-day trial and every feature', async () => {
      const r = await api('POST', '/admin/subscription-plans', { token: state.adminToken, body: {
        code: 'FSC_START', name: 'FSC Start', price: 150000, billing_interval: 'month', trial_days: 14,
        features: { analytics: true, exports: true, advanced_reports: true, max_employees: 5 } } });
      L.expectEq('plan created', r.status, 201);
      state.planId = r.json.data.plan.id;
      run.save();
      const db = one(`SELECT code, price::int AS price, trial_days, is_active, limits FROM subscription_plans WHERE id = ${state.planId}`);
      L.expectEq('plan row', [db.code, db.price, db.trial_days, db.is_active, db.limits.max_employees], ['FSC_START', 150000, 14, true, 5]);
      const audit = one(`SELECT count(*)::int AS n FROM audit_logs WHERE action = 'subscription_plan.created' AND subject_id = ${state.planId}`);
      L.expectEq('audit', audit.n, 1);
      return { api: 'POST admin/subscription-plans 201', sql: `plan ${state.planId}: 150 000 a month, 14 trial days, ${JSON.stringify(db.limits)}; audit subscription_plan.created` };
    });

    await step('S0.5', 'Create the factory with its owner, coordinates and the trial plan (P2)', async () => {
      state.owner = { phone: phone('90', 1), email: `fsc-owner-${RID}@fsc.invalid`, password: L.randomPassword('Own') };
      run.save();
      const r = await api('POST', '/admin/factories', { token: state.adminToken, body: {
        display_name: 'FSC Gilam Yuvish', legal_name: 'FSC Gilam Yuvish MCHJ', phone: '+998712001010', city: 'Toshkent', district: 'Mirobod',
        address_line: 'Amir Temur koʻchasi, 1', latitude: FACTORY.lat, longitude: FACTORY.lng, subscription_plan_id: state.planId,
        // What the admin web's form sends (frontend/src/lib/body.ts; its pickup and delivery boxes start ticked).
        accepts_orders: true, accepts_pickup: true, accepts_delivery: true, minimum_order_amount: 0,
        owner: { first_name: 'Aziz', last_name: 'Karimov', phone: state.owner.phone, email: state.owner.email, password: state.owner.password, password_confirmation: state.owner.password } } });
      L.expectEq('factory created', r.status, 201);
      state.factoryId = r.json.data.factory.id;
      run.save();
      const db = one(`SELECT f.status, f.accepts_orders, f.accepts_pickup, f.accepts_delivery, u.role, s.status AS sub, s.subscription_plan_id AS plan
        FROM factories f JOIN users u ON u.id = f.owner_id JOIN subscriptions s ON s.factory_id = f.id WHERE f.id = ${state.factoryId}`);
      L.expectEq('factory + owner + trial', [db.status, db.role, db.sub, db.plan], ['active', 'factory_owner', 'trialing', state.planId]);
      const audit = rows(`SELECT action FROM audit_logs WHERE factory_id = ${state.factoryId} ORDER BY id`).map((a) => a.action);
      for (const a of ['factory.created', 'owner.created', 'subscription.assigned']) L.expectTrue(`audit ${a}`, audit.includes(a));
      return { api: `POST admin/factories 201 (factory ${state.factoryId}, subscription ${r.json.data.factory.subscription?.state})`, sql: `factory active; owner factory_owner; trialing on plan ${state.planId}; audit ${audit.join(', ')}` };
    });

    // ------------------------------------------------ S1 Owner
    await step('S1.1', 'Owner signs in; empty dashboard; a push device', async () => {
      state.ownerToken = await login(state.owner.email, state.owner.password);
      run.save();
      const ctx = await api('GET', '/organization/context', { token: state.ownerToken });
      const d = await api('GET', '/organization/dashboard', { token: state.ownerToken });
      L.expectEq('context + empty dashboard', [ctx.status, d.status, d.json.data.dashboard.cash_collected, d.json.data.dashboard.orders.created], [200, 200, 0, 0]);
      await registerDevice('owner', state.ownerToken);
      return { api: 'GET organization/context 200; GET organization/dashboard 200 (0 soʻm, 0 orders); POST devices 201', sql: 'one device for the owner\'s session' };
    });

    const services = [
      { key: 'carpet', name: 'Gilam yuvish', kind: 'main', pricing_unit: 'sqm', price: 12000 },
      { key: 'stain', name: 'Dogʻlarni ketkazish', kind: 'additional', pricing_unit: 'fixed', price: 20000 },
      { key: 'antibac', name: 'Antibakterial ishlov', kind: 'additional', pricing_unit: 'sqm', price: 3000 },
      { key: 'delivery', name: 'Yetkazib berish', kind: 'delivery', pricing_unit: 'fixed', price: 15000 },
    ];
    await step('S1.2', 'Manage services and prices: four services with their prices', async () => {
      state.services = {};
      for (const s of services) {
        const r = await api('POST', '/organization/services', { token: state.ownerToken, body: { name: s.name, kind: s.kind, pricing_unit: s.pricing_unit, is_active: true, price: s.price } });
        L.expectEq(`create ${s.name}`, r.status, 201);
        state.services[s.key] = r.json.data.service.id;
      }
      run.save();
      const db = rows(`SELECT s.name, s.kind, s.pricing_unit, p.amount::int AS price FROM services s JOIN service_prices p ON p.service_id = s.id AND p.effective_to IS NULL WHERE s.factory_id = ${state.factoryId} ORDER BY s.id`);
      L.expectEq('rows', db.map((x) => `${x.kind}/${x.pricing_unit}/${x.price}`), services.map((s) => `${s.kind}/${s.pricing_unit}/${s.price}`));
      return { api: '4 × POST organization/services 201', sql: db.map((x) => `${x.name} ${x.kind} ${x.pricing_unit} ${x.price}`).join('; ') };
    });

    await step('S1.3', 'Settings: accepting app orders, pickup and delivery on', async () => {
      const r = await api('GET', '/organization/settings', { token: state.ownerToken });
      const s = r.json.data.settings;
      L.expectEq('settings', [r.status, s.accepts_orders, s.accepts_pickup, s.accepts_delivery], [200, true, true, true]);
      return { api: 'GET organization/settings 200: orders, pickup, delivery on', sql: 'factories.accepts_* true' };
    });

    const employees = [
      { key: 'employeeA', first_name: 'Dilshod', last_name: 'Rahimov', phone: phone('91', 2), position: 'Usta',
        permissions: ['customers.view', 'orders.measure', 'orders.status_update', 'orders.update', 'orders.view', 'payments.create', 'payments.view', 'pricing.view'] },
      { key: 'employeeB', first_name: 'Sardor', last_name: 'Toshev', phone: phone('93', 3), position: 'Haydovchi', permissions: ['orders.status_update', 'orders.view'] },
    ];
    await step('S1.4', 'Manage employees: an order worker with payments, a second one without', async () => {
      for (const e of employees) {
        state[e.key] = { phone: e.phone, password: L.randomPassword('Emp') };
        const r = await api('POST', '/organization/employees', { token: state.ownerToken, body: {
          first_name: e.first_name, last_name: e.last_name, phone: e.phone, position: e.position, password: state[e.key].password, password_confirmation: state[e.key].password, permissions: e.permissions } });
        L.expectEq(`create ${e.first_name}`, r.status, 201);
        state[e.key].employeeId = r.json.data.employee.id;
        state[e.key].token = await login(e.phone, state[e.key].password);
        run.save();
        await registerDevice(e.key, state[e.key].token);
        const perms = rows(`SELECT p.key FROM employees em JOIN users u ON u.id = em.user_id JOIN employee_permissions ep ON ep.employee_id = em.id JOIN permissions p ON p.id = ep.permission_id
          WHERE em.factory_id = ${state.factoryId} AND u.phone = '${e.phone}' ORDER BY p.key`).map((x) => x.key);
        L.expectEq(`${e.first_name} permissions`, perms, e.permissions);
      }
      return { api: '2 × POST organization/employees 201; each signs in; POST devices', sql: `A: ${employees[0].permissions.join(', ')}; B: ${employees[1].permissions.join(', ')}` };
    });

    // ------------------------------------------------ S2 Customer
    await step('S2.1', 'Customer registers with a new phone (no SMS code: D4)', async () => {
      state.customer = { name: 'Malika', phone: phone('94', 4), password: L.randomPassword('Cus') };
      const r = await api('POST', '/auth/register', { body: { name: state.customer.name, phone: state.customer.phone, password: state.customer.password, password_confirmation: state.customer.password, device_name: 'FSC A2' } });
      L.expectEq('registered', r.status, 201);
      state.customer.token = r.json.data.token.access_token;
      run.save();
      await registerDevice('customer', state.customer.token);
      const db = one(`SELECT u.role, u.status, u.phone_verified_at IS NULL AS unverified, (SELECT count(*)::int FROM customer_profiles cp WHERE cp.user_id = u.id) AS profiles FROM users u WHERE u.phone = '${state.customer.phone}'`);
      L.expectEq('customer row', db, { role: 'customer', status: 'active', unverified: true, profiles: 1 });
      return { api: 'POST auth/register 201 (token); POST devices 201', sql: 'customer, active, phone not verified, one profile' };
    });

    await step('S2.2', 'Find nearby factory with its distance', async () => {
      const r = await api('GET', `/factories/nearby?latitude=${GEO.latitude}&longitude=${GEO.longitude}`, { token: state.customer.token });
      const item = (r.json.data.factories ?? []).find((f) => f.id === state.factoryId);
      L.expectTrue('listed', r.status === 200 && item);
      const expected = haversineKm(FACTORY, { lat: GEO.latitude, lng: GEO.longitude });
      L.expectTrue(`distance ${item.distance_km} ≈ ${expected.toFixed(3)}`, Math.abs(Number(item.distance_km) - expected) < 0.01);
      return { api: `GET factories/nearby 200: distance_km ${item.distance_km}`, sql: `great-circle distance ${expected.toFixed(3)} km` };
    });

    await step('S2.3', 'Select factory: its services and prices', async () => {
      const r = await api('GET', `/factories/${state.factoryId}`, { token: state.customer.token });
      const apiPrices = Object.fromEntries(r.json.data.factory.services.map((s) => [s.name, s.price?.amount ?? s.price ?? s.current_price?.amount]));
      const dbPrices = Object.fromEntries(rows(`SELECT s.name, p.amount::int AS amount FROM services s JOIN service_prices p ON p.service_id = s.id AND p.effective_to IS NULL WHERE s.factory_id = ${state.factoryId} AND s.is_active ORDER BY s.id`).map((x) => [x.name, x.amount]));
      L.expectEq('API prices = SQL prices', apiPrices, dbPrices);
      return { api: `GET factories/${state.factoryId} 200: ${JSON.stringify(apiPrices)}`, sql: 'the same current prices' };
    });

    await step('S2.4', 'The server calculates the estimate: 3.00 × 2.00 m carpet + stain removal', async () => {
      const r = await api('POST', `/factories/${state.factoryId}/estimate`, { token: state.customer.token, body: { items: [{ service_id: state.services.carpet, length: '3.00', width: '2.00' }, { service_id: state.services.stain }] } });
      L.expectEq('estimate 72 000 + 20 000', [r.status, r.json.data.estimate.total, r.json.data.is_final], [200, 92000, false]);
      return { api: 'POST factories/{id}/estimate 200: 92 000', sql: 'stores nothing' };
    });

    await step('S2.5', 'Delivery to a new address, place the order; order.new to the staff through the queue worker', async () => {
      const a = await api('POST', '/customer/addresses', { token: state.customer.token, body: { title: 'Uy', address_line: 'Chilonzor tumani, 9-kvartal, 12-uy', apartment: '24', floor: '3', latitude: GEO.latitude, longitude: GEO.longitude } });
      L.expectEq('address', a.status, 201);
      const r = await api('POST', `/customer/factories/${state.factoryId}/orders`, { token: state.customer.token, headers: { 'Idempotency-Key': key() }, body: {
        items: [{ service_id: state.services.carpet, length: '3.00', width: '2.00' }, { service_id: state.services.stain }, { service_id: state.services.delivery }],
        pickup_required: false, delivery_required: true, delivery_address_id: a.json.data.address.id, customer_note: 'Gilam juda eski, ehtiyot boʻling.' } });
      L.expectEq('order placed', r.status, 201);
      state.orderA = { id: r.json.data.order.id, number: r.json.data.order.order_number ?? r.json.data.order.number };
      run.save();
      const id = state.orderA.id;
      const db = one(`SELECT o.status, o.source, o.estimated_total::int AS total, fc.source AS customer_source, fc.user_id IS NOT NULL AS linked,
        (SELECT string_agg(i.kind || ':' || i.estimated_amount::int, ',' ORDER BY i.id) FROM order_items i WHERE i.order_id = o.id) AS lines,
        (SELECT count(*)::int FROM order_status_histories h WHERE h.order_id = o.id) AS history,
        (SELECT count(*)::int FROM audit_logs al WHERE al.action = 'order.created' AND al.subject_id = o.id) AS audit
        FROM orders o JOIN factory_customers fc ON fc.id = o.factory_customer_id WHERE o.id = ${id}`);
      L.expectEq('order row', [db.status, db.source, db.total, db.lines, db.history, db.audit, db.customer_source, db.linked], ['pending', 'app', 107000, 'main:72000,additional:20000,delivery:15000', 1, 1, 'app', true]);
      const staff = [userId(state.owner.email), userId(state.employeeA.phone), userId(state.employeeB.phone)].sort((x, y) => x - y);
      await waitFor('order.new stored for the staff', () => JSON.stringify(staffNotified('order.new', id)) === JSON.stringify(staff));
      await waitFor('order.new pushed to the three staff devices', () => ['owner', 'employeeA', 'employeeB'].every((k) => pushesTo(k).includes('order.new')));
      L.expectEq('nothing to the customer', pushesTo('customer').includes('order.new'), false);
      return { api: `POST customer/addresses 201; POST customer/factories/{id}/orders 201 (${state.orderA.number})`,
        sql: `pending, app; ${db.lines} = 107 000; 1 history row; audit order.created; factory customer (app, linked); order.new → users ${staff.join(', ')}; push.sent for their devices in the queue container's log` };
    });

    // ------------------------------------------------ S3 Employee
    const A = () => state.employeeA.token;
    const id = () => state.orderA.id;
    await step('S3.1', 'The employee: one unread notification; the order waits for acceptance', async () => {
      const u = await api('GET', '/notifications/unread-count', { token: A() });
      const o = await api('GET', `/organization/orders/${id()}`, { token: A() });
      L.expectEq('unread + pending', [u.json.data.unread_count, o.status, o.json.data.order.status], [1, 200, 'pending']);
      return { api: 'GET notifications/unread-count 1; GET organization/orders/{id} pending' };
    });

    await step('S3.2', 'Accept → received at the factory → measuring', async () => {
      const calls = [await api('POST', `/organization/orders/${id()}/accept`, { token: A() }),
        await api('POST', `/organization/orders/${id()}/status`, { token: A(), body: { status: 'received' } }),
        await api('POST', `/organization/orders/${id()}/status`, { token: A(), body: { status: 'measuring' } })];
      L.expectEq('3 × 200', calls.map((c) => c.status), [200, 200, 200]);
      L.expectEq('history', orderRow(id()).history, 'pending,accepted,received,measuring');
      await waitFor('customer told', () => { const n = customerTypes(); return n.includes('order.accepted') && n.includes('order.received'); });
      return { api: 'accept 200, status received 200, status measuring 200', sql: 'history pending,accepted,received,measuring; order.accepted, order.received to the customer' };
    });

    await step('S3.3', 'Measure the carpet: 3.10 × 2.00 m', async () => {
      const o = await api('GET', `/organization/orders/${id()}`, { token: A() });
      state.carpetItem = o.json.data.order.items.find((i) => i.kind === 'main').id;
      run.save();
      const r = await api('POST', `/organization/orders/${id()}/items/${state.carpetItem}/measurement`, { token: A(), body: { length: '3.10', width: '2.00' } });
      const item = one(`SELECT final_quantity::text AS q, final_amount::int AS amount FROM order_items WHERE id = ${state.carpetItem}`);
      L.expectEq('measured', [r.status, Number(item.q), item.amount], [200, 6.2, 74400]);
      return { api: 'POST …/items/{item}/measurement 200', sql: '6.2000 m² × 12 000 = 74 400' };
    });

    await step('S3.4', 'Add services: orders.update without services.view lists the active services, one service alone is refused (C1)', async () => {
      const o = await api('GET', `/organization/orders/${id()}`, { token: A() });
      const s = await api('GET', '/organization/services', { token: A() });
      const detail = await api('GET', `/organization/services/${state.services.antibac}`, { token: A() });
      const items = s.json?.data?.items ?? [];
      L.expectEq('edit_items offered, the list served with the active services, the detail refused',
        [o.json.data.order.staff_actions.edit_items, s.status, items.length, items.every((i) => i.is_active === true), detail.status], [true, 200, 4, true, 403]);
      return { api: 'GET organization/orders/{id}: staff_actions.edit_items true; GET organization/services 200 (4 services, all active); GET organization/services/{id} 403' };
    });

    await step('S3.5', 'The owner grants services.view', async () => {
      const perms = [...employees[0].permissions, 'services.view'].sort();
      const r = await api('PUT', `/organization/employees/${state.employeeA.employeeId}/permissions`, { token: state.ownerToken, body: { permissions: perms } });
      const s = await api('GET', `/organization/services/${state.services.antibac}`, { token: A() });
      L.expectEq('granted, takes effect on the next request', [r.status, r.json.data.granted, s.status], [200, ['services.view'], 200]);
      return { api: 'PUT organization/employees/{id}/permissions 200 (granted services.view); GET organization/services/{id} 200 for the employee', sql: 'employee_permissions + services.view' };
    });

    await step('S3.6', 'Add the antibacterial line during measuring (P3), measured too', async () => {
      const add = await api('POST', `/organization/orders/${id()}/items`, { token: A(), body: { service_id: state.services.antibac, length: '3.10', width: '2.00' } });
      L.expectEq('added', add.status, 201);
      const item = add.json.data.order.items.find((i) => i.service_id === state.services.antibac);
      const m = await api('POST', `/organization/orders/${id()}/items/${item.id}/measurement`, { token: A(), body: { length: '3.10', width: '2.00' } });
      L.expectEq('measured', m.status, 200);
      const lines = rows(`SELECT service_name, coalesce(final_amount, estimated_amount)::int AS amount FROM order_items WHERE order_id = ${id()} ORDER BY id`);
      L.expectEq('lines', lines.map((l) => `${l.service_name}:${l.amount}`), ['Gilam yuvish:74400', 'Dogʻlarni ketkazish:20000', 'Yetkazib berish:15000', 'Antibakterial ishlov:18600']);
      return { api: 'POST …/items 201; POST …/measurement 200', sql: lines.map((l) => `${l.service_name} ${l.amount}`).join('; ') };
    });

    await step('S3.7', 'Final amount; washing and new lines refused until the customer confirms', async () => {
      const f = await api('POST', `/organization/orders/${id()}/finalize`, { token: A() });
      const o = orderRow(id());
      L.expectEq('final price', [f.status, o.status, o.priced, o.final_total], [200, 'measuring', true, 128000]);
      const wash = await api('POST', `/organization/orders/${id()}/status`, { token: A(), body: { status: 'washing' } });
      const add = await api('POST', `/organization/orders/${id()}/items`, { token: A(), body: { service_id: state.services.antibac, length: '1.00', width: '1.00' } });
      L.expectEq('refused', [wash.status, add.status], [422, 422]);
      await waitFor('order.final_priced stored and pushed to the customer', () => customerTypes().includes('order.final_priced') && pushesTo('customer').includes('order.final_priced'));
      return { api: `finalize 200; washing 422; new line 422 (${add.json?.message ?? ''})`, sql: 'final 74 400 + 20 000 + 18 600 + 15 000 = 128 000; order.final_priced to the customer, pushed' };
    });

    // ------------------------------------------------ S4 Customer confirms
    await step('S4.1', 'The customer sees estimate, final price and the difference; no staff-only fields', async () => {
      const r = await api('GET', `/customer/orders/${id()}`, { token: state.customer.token });
      const o = r.json.data.order;
      const body = JSON.stringify(o);
      const db = orderRow(id());
      L.expectEq('estimate / final', [r.status, db.est, db.final_total, o.awaiting_final_confirmation, o.customer_actions.can_confirm_final], [200, 125600, 128000, true, true]);
      L.expectTrue('no internal note, staff actions or actors', !body.includes('internal_note') && !body.includes('staff_actions') && !body.includes('measured_by'));
      return { api: `GET customer/orders/{id} 200: final 128 000, awaiting confirmation, can_confirm_final`, sql: 'estimated_total 125 600 (staff line included), final_total 128 000' };
    });

    await step('S4.2', 'The customer confirms; the staff are told', async () => {
      const r = await api('POST', `/customer/orders/${id()}/confirm-final`, { token: state.customer.token });
      L.expectEq('confirmed', r.status, 200);
      const staff = [userId(state.owner.email), userId(state.employeeA.phone), userId(state.employeeB.phone)].sort((x, y) => x - y);
      await waitFor('order.price_confirmed to the staff, pushed', () => JSON.stringify(staffNotified('order.price_confirmed', id())) === JSON.stringify(staff)
        && ['owner', 'employeeA', 'employeeB'].every((k) => pushesTo(k).includes('order.price_confirmed')));
      return { api: 'POST customer/orders/{id}/confirm-final 200', sql: `final_confirmed_at set; order.price_confirmed → ${staff.join(', ')}, pushed` };
    });

    // ------------------------------------------------ S5 Employee: washing → payments → delivery
    await step('S5.1', 'Washing → drying → ready', async () => {
      const r = [];
      for (const s of ['washing', 'drying', 'ready']) r.push((await api('POST', `/organization/orders/${id()}/status`, { token: A(), body: { status: s } })).status);
      L.expectEq('3 × 200', r, [200, 200, 200]);
      await waitFor('customer told', () => ['order.washing', 'order.drying', 'order.ready'].every((t) => customerTypes().includes(t)));
      return { api: '3 × POST …/status 200', sql: `history ${orderRow(id()).history}` };
    });

    await step('S5.2', 'A 50 000 cash payment; more than the remaining amount is refused', async () => {
      const over = await api('POST', `/organization/orders/${id()}/payments`, { token: A(), headers: { 'Idempotency-Key': key() }, body: { amount: 200000, method: 'cash' } });
      const pay = await api('POST', `/organization/orders/${id()}/payments`, { token: A(), headers: { 'Idempotency-Key': key() }, body: { amount: 50000, method: 'cash' } });
      const o = orderRow(id());
      L.expectEq('refused, then recorded', [over.status, pay.status, o.paid, o.remaining], [422, 201, 50000, 78000]);
      return { api: `200 000: ${over.status} (${over.json?.message ?? ''}); 50 000 cash: 201`, sql: 'paid 50 000, remaining 78 000' };
    });

    await step('S5.3', 'The employee without payment permissions is refused; the rest by card (and its retry is not recorded twice)', async () => {
      const b = await api('POST', `/organization/orders/${id()}/payments`, { token: state.employeeB.token, headers: { 'Idempotency-Key': key() }, body: { amount: 1000, method: 'cash' } });
      const k = key();
      const card = await api('POST', `/organization/orders/${id()}/payments`, { token: A(), headers: { 'Idempotency-Key': k }, body: { amount: 78000, method: 'card' } });
      const retry = await api('POST', `/organization/orders/${id()}/payments`, { token: A(), headers: { 'Idempotency-Key': k }, body: { amount: 78000, method: 'card' } });
      const db = one(`SELECT o.paid_amount::int AS paid, o.remaining_amount::int AS remaining, (SELECT string_agg(p.method || ':' || p.amount::int, ',' ORDER BY p.id) FROM payments p WHERE p.order_id = o.id) AS payments FROM orders o WHERE o.id = ${id()}`);
      L.expectEq('B refused; card once; retry answered with the same payment', [b.status, card.status, retry.status, retry.json?.data?.payment?.id === card.json?.data?.payment?.id, db.payments, db.remaining], [403, 201, 201, true, 'cash:50000,card:78000', 0]);
      await waitFor('payment.received ×2 to the customer', () => customerTypes().filter((t) => t === 'payment.received').length === 2);
      return { api: `employee B 403; card 201; the same Idempotency-Key again 201 with the same payment id ${card.json.data.payment.id} (replayed)`, sql: 'cash 50 000 + card 78 000 = 128 000, remaining 0; two payment.received' };
    });

    await step('S5.4', 'Out for delivery → delivered and completed', async () => {
      const r = [];
      for (const s of ['delivering', 'completed']) r.push((await api('POST', `/organization/orders/${id()}/status`, { token: A(), body: { status: s } })).status);
      const db = one(`SELECT completed_at IS NOT NULL AS completed, (SELECT string_agg(to_status || coalesce('(' || (metadata->>'event') || ')', ''), ',' ORDER BY id) FROM order_status_histories WHERE order_id = ${id()}) AS history FROM orders WHERE id = ${id()}`);
      L.expectEq('completed', [r, db.completed, db.history], [[200, 200], true, 'pending(created),accepted,received,measuring,measuring(final_priced),measuring(final_price_confirmed),washing,drying,ready,delivering,completed']);
      await waitFor('customer told: delivering, completed', () => customerTypes().includes('order.delivering') && customerTypes().includes('order.completed'));
      return { api: '2 × POST …/status 200', sql: `history ${db.history}; order.delivering, order.completed to the customer (queue worker)` };
    });

    // ------------------------------------------------ S6 Customer: track, notifications, a declined second order
    await step('S6.1', 'Track order: completed, paid in full', async () => {
      const r = await api('GET', `/customer/orders/${id()}`, { token: state.customer.token });
      const list = await api('GET', '/customer/orders?state=closed', { token: state.customer.token });
      L.expectEq('completed, in history', [r.json.data.order.status, (list.json.data.items ?? []).some((o) => o.id === id())], ['completed', true]);
      const db = orderRow(id());
      L.expectEq('paid / remaining', [db.paid, db.remaining], [128000, 0]);
      return { api: 'GET customer/orders/{id} completed; GET customer/orders?state=closed lists it', sql: 'paid 128 000, remaining 0' };
    });

    await step('S6.2', 'Notifications: every event of the order, the same pushes, then all read', async () => {
      const expected = ['order.accepted', 'order.received', 'order.final_priced', 'order.washing', 'order.drying', 'order.ready', 'payment.received', 'payment.received', 'order.delivering', 'order.completed'];
      // The pushes are queue jobs of their own: give the worker its few seconds.
      await waitFor('every push of the order logged for the customer\'s device', () => JSON.stringify([...pushesTo('customer')].sort()) === JSON.stringify([...expected].sort()));
      const n = await api('GET', '/notifications?per_page=50', { token: state.customer.token });
      const apiTypes = n.json.data.items.map((x) => x.type).reverse();
      const types = customerTypes();
      L.expectEq('stored = API = expected', [types, apiTypes], [expected, expected]);
      const read = await api('POST', '/notifications/read-all', { token: state.customer.token });
      const unread = one(`SELECT count(*) FILTER (WHERE read_at IS NULL)::int AS n FROM notifications WHERE notifiable_id = ${userId(state.customer.phone)}`).n;
      L.expectEq('all read', [read.status, read.json.data.marked, unread], [200, 10, 0]);
      return { api: `GET notifications: ${apiTypes.length} items; POST notifications/read-all 200 (marked 10)`, sql: `${types.join(', ')}; the same 10 push.sent for the customer's device; 0 unread` };
    });

    await step('S6.3', 'A second order, self drop-off (2.00 × 1.50 m)', async () => {
      const r = await api('POST', `/customer/factories/${state.factoryId}/orders`, { token: state.customer.token, headers: { 'Idempotency-Key': key() }, body: {
        items: [{ service_id: state.services.carpet, length: '2.00', width: '1.50' }], pickup_required: false, delivery_required: false } });
      L.expectEq('placed', r.status, 201);
      state.orderB = { id: r.json.data.order.id };
      run.save();
      const db = one(`SELECT status, delivery_required, pickup_required, estimated_total::int AS total FROM orders WHERE id = ${state.orderB.id}`);
      L.expectEq('order B', db, { status: 'pending', delivery_required: false, pickup_required: false, total: 36000 });
      return { api: 'POST customer/factories/{id}/orders 201', sql: 'pending, no pickup or delivery, 36 000' };
    });

    await step('S6.4', 'Measured 2.10 × 1.50 and priced; the customer declines the final price with a reason', async () => {
      const idB = state.orderB.id;
      const calls = [];
      for (const [m, p, body] of [['POST', 'accept'], ['POST', 'status', { status: 'received' }], ['POST', 'status', { status: 'measuring' }]]) calls.push((await api(m, `/organization/orders/${idB}/${p}`, { token: A(), body })).status);
      const d = await api('GET', `/organization/orders/${idB}`, { token: A() });
      const item = d.json.data.order.items.find((i) => i.kind === 'main');
      calls.push((await api('POST', `/organization/orders/${idB}/items/${item.id}/measurement`, { token: A(), body: { length: '2.10', width: '1.50' } })).status);
      calls.push((await api('POST', `/organization/orders/${idB}/finalize`, { token: A() })).status);
      L.expectEq('staff calls', calls, [200, 200, 200, 200, 200]);
      L.expectEq('final 3.15 m² × 12 000', orderRow(idB).final_total, 37800);
      const c = await api('POST', `/customer/orders/${idB}/cancel`, { token: state.customer.token, body: { reason: 'Narx men kutgandan qimmat' } });
      const db = one(`SELECT status, cancellation_reason, remaining_amount::int AS remaining, (SELECT metadata->>'event' FROM order_status_histories WHERE order_id = ${idB} ORDER BY id DESC LIMIT 1) AS last_event FROM orders WHERE id = ${idB}`);
      L.expectEq('declined', [c.status, db.status, db.cancellation_reason, db.remaining, db.last_event], [200, 'cancelled', 'Narx men kutgandan qimmat', 0, 'final_price_declined']);
      await waitFor('order.price_declined to the three staff', () => staffNotified('order.price_declined', idB).length === 3);
      return { api: 'accept, received, measuring, measurement, finalize 200; POST customer/orders/{id}/cancel 200', sql: 'cancelled with the reason, owes nothing; final_price_declined; order.price_declined → owner, A, B' };
    });

    // ------------------------------------------------ S7 Owner
    const O = () => state.ownerToken;
    await step('S7.1', 'Manage customers: the app customer with statistics', async () => {
      const list = await api('GET', '/organization/customers?search=Malika', { token: O() });
      const c = list.json.data.items.find((x) => x.name === 'Malika');
      state.appCustomerId = c.id;
      run.save();
      const s = await api('GET', `/organization/customers/${c.id}/statistics`, { token: O() });
      const st = s.json.data.statistics;
      L.expectEq('statistics', [s.status, st.orders.total, st.orders.completed, st.orders.cancelled, st.total_paid, st.outstanding], [200, 2, 1, 1, 128000, 0]);
      return { api: `GET organization/customers/${c.id}/statistics 200: 2 orders (1 completed, 1 cancelled), paid 128 000`, sql: 'factory customer source app' };
    });

    await step('S7.2', 'A walk-in customer and a manual order for them, accepted and left unpaid', async () => {
      const c = await api('POST', '/organization/customers', { token: O(), body: { name: 'Sardor Aliyev', phone: phone('97', 5) } });
      L.expectEq('customer', c.status, 201);
      const o = await api('POST', '/organization/orders', { token: O(), headers: { 'Idempotency-Key': key() }, body: { factory_customer_id: c.json.data.customer.id, items: [{ service_id: state.services.carpet, length: '4.00', width: '2.50' }] } });
      L.expectEq('manual order', o.status, 201);
      state.orderC = { id: o.json.data.order.id };
      run.save();
      const acc = await api('POST', `/organization/orders/${state.orderC.id}/accept`, { token: O() });
      const db = one(`SELECT o.source, o.status, o.estimated_total::int AS total, o.remaining_amount::int AS remaining, fc.user_id IS NULL AS walk_in FROM orders o JOIN factory_customers fc ON fc.id = o.factory_customer_id WHERE o.id = ${state.orderC.id}`);
      L.expectEq('order C', [acc.status, db], [200, { source: 'manual', status: 'accepted', total: 120000, remaining: 120000, walk_in: true }]);
      return { api: 'POST organization/customers 201; POST organization/orders 201; accept 200', sql: 'manual, accepted, 120 000 unpaid; walk-in' };
    });

    await step('S7.3', 'Manage expenses: rent with a receipt (multipart) in the S3 bucket', async () => {
      const r = await api('POST', '/organization/expenses', { token: O(), form: { category: 'rent', amount: '300000', spent_on: today, receipt: { file: L.RECEIPT, name: 'receipt.png', type: 'image/png' } } });
      L.expectEq('expense', [r.status, r.json?.data?.expense?.has_receipt], [201, true]);
      const db = one(`SELECT e.category, e.amount::int AS amount, m.path, m.mime_type FROM expenses e JOIN media m ON m.model_id = e.id AND m.model_type = 'expense' WHERE e.id = ${r.json.data.expense.id}`);
      const listed = execFileSync('docker', ['exec', C.ops, 'rclone', 'lsf', `media:${smoke.AWS_BUCKET}/${path.posix.dirname(db.path)}`], { encoding: 'utf8' });
      L.expectEq('row + object', [db.category, db.amount, db.mime_type, listed.split('\n').includes(path.posix.basename(db.path))], ['rent', 300000, 'image/png', true]);
      const url = r.json.data.expense.receipt?.url ?? '';
      return { api: `POST organization/expenses 201 (multipart), receipt URL signed: ${/X-Amz-Signature=/.test(url)}`, sql: `expense rent 300 000; media image/png; the object is in bucket ${smoke.AWS_BUCKET}` };
    });

    await step('S7.4', 'Dashboard: cash today and the outstanding balance = SQL', async () => {
      const d = (await api('GET', '/organization/dashboard', { token: O() })).json.data.dashboard;
      const money = one(`SELECT coalesce(sum(amount) FILTER (WHERE type = 'payment'), 0)::int AS cash FROM payments WHERE factory_id = ${state.factoryId}`);
      const debt = one(`SELECT count(*)::int AS n, coalesce(sum(remaining_amount), 0)::int AS sum FROM orders WHERE factory_id = ${state.factoryId} AND status NOT IN ('cancelled', 'rejected') AND remaining_amount > 0`);
      L.expectEq('API = SQL', [d.cash_collected, d.receivables.outstanding, d.receivables.orders_with_balance], [money.cash, debt.sum, debt.n]);
      L.expectEq('values', [money.cash, debt.sum, debt.n], [128000, 120000, 1]);
      return { api: `GET organization/dashboard: cash_collected ${d.cash_collected}, receivables ${d.receivables.outstanding} (${d.receivables.orders_with_balance})`, sql: 'payments 128 000; 1 open order owing 120 000' };
    });

    await step('S7.5', 'Revenue, expenses and the operating result: today, this month, this quarter', async () => {
      const out = [];
      for (const period of ['today', 'month', 'quarter']) {
        const d = (await api('GET', `/organization/dashboard?period=${period}`, { token: O() })).json.data.dashboard;
        const m = Object.fromEntries(d.by_method.map((x) => [x.method, x.net]));
        L.expectEq(`${period}`, [d.net_cash, d.expenses, d.operating_result, m.cash, m.card], [128000, 300000, -172000, 50000, 78000]);
        out.push(`${period}: net ${d.net_cash}, expenses ${d.expenses}, result ${d.operating_result}`);
      }
      const db = one(`SELECT (SELECT sum(amount)::int FROM payments WHERE factory_id = ${state.factoryId} AND type = 'payment') AS cash, (SELECT sum(amount)::int FROM expenses WHERE factory_id = ${state.factoryId} AND deleted_at IS NULL) AS expenses`);
      L.expectEq('SQL', db.cash - db.expenses, -172000);
      return { api: out.join('; '), sql: '128 000 − 300 000 = −172 000; cash 50 000, card 78 000' };
    });

    await step('S7.6', 'Payments journal: the two payments', async () => {
      const r = await api('GET', '/organization/payments', { token: O() });
      L.expectEq('journal', [r.json.data.items.length, r.json.data.totals.net], [2, 128000]);
      return { api: 'GET organization/payments: 2 rows, net 128 000', sql: 'cash 50 000, card 78 000' };
    });

    await step('S7.7', 'Analytics and a CSV export of the payments', async () => {
      const t = await api('GET', '/organization/analytics/trend?period=month', { token: O() });
      L.expectEq('trend totals = dashboard', [t.status, t.json.data.trend.totals.net_revenue, t.json.data.trend.totals.expenses], [200, 128000, 300000]);
      const csv = await api('GET', `/organization/exports/payments?from=${today}&to=${today}`, { token: O(), headers: { Accept: 'text/csv' } });
      const text = csv.buf.toString('utf8').replace(/^﻿/, '');
      L.expectEq('CSV', [csv.status, [...csv.buf.subarray(0, 3)], text.trim().split(/\r\n/).length], [200, [0xef, 0xbb, 0xbf], 3]);
      return { api: `GET organization/analytics/trend 200 (net 128 000, expenses 300 000); GET organization/exports/payments 200 ${csv.headers['content-type']}`, sql: 'CSV: BOM, header + 2 payment rows' };
    });

    await step('S7.8', 'A new carpet price takes effect; the finished order keeps its price', async () => {
      const r = await api('POST', `/organization/services/${state.services.carpet}/prices`, { token: O(), body: { amount: 13000 } });
      const prices = rows(`SELECT amount::int AS amount, effective_to IS NULL AS current FROM service_prices WHERE service_id = ${state.services.carpet} ORDER BY id`);
      const snap = one(`SELECT unit_price::int AS p FROM order_items WHERE id = ${state.carpetItem}`);
      L.expectEq('history + snapshot', [r.status, prices, snap.p], [201, [{ amount: 12000, current: false }, { amount: 13000, current: true }], 12000]);
      const pub = await api('GET', `/factories/${state.factoryId}`, { token: state.customer.token });
      const shown = pub.json.data.factory.services.find((s) => s.id === state.services.carpet);
      L.expectEq('the directory shows 13 000', shown.price?.amount ?? shown.price, 13000);
      return { api: 'POST organization/services/{id}/prices 201; GET factories/{id}: 13 000', sql: '12 000 closed, 13 000 current; order A keeps 12 000' };
    });

    await step('S7.9', 'Subscription: trial, plan and limits (view only, P1)', async () => {
      const r = await api('GET', '/organization/subscription', { token: O() });
      const s = r.json.data;
      const flat = JSON.stringify(s);
      L.expectTrue(`trialing on FSC Start, employees 2 of 5: ${flat.slice(0, 300)}`, r.status === 200 && flat.includes('"trialing"') && flat.includes('FSC Start') && s.usage?.max_employees?.used === 2 && s.usage?.max_employees?.allowed === 5);
      return { api: 'GET organization/subscription 200: trialing, FSC Start, employees 2 / 5', sql: 'subscription trialing' };
    });

    await step('S7.10', 'Block an employee (sessions end at once), then restore', async () => {
      const s = await api('POST', `/organization/employees/${state.employeeB.employeeId}/suspend`, { token: O() });
      const refused = await api('GET', '/organization/orders', { token: state.employeeB.token });
      const u = one(`SELECT status, (SELECT count(*)::int FROM personal_access_tokens t WHERE t.tokenable_id = users.id) AS tokens FROM users WHERE phone = '${state.employeeB.phone}'`);
      L.expectEq('blocked', [s.status, refused.status, u.status, u.tokens], [200, 401, 'suspended', 0]);
      const a = await api('POST', `/organization/employees/${state.employeeB.employeeId}/activate`, { token: O() });
      state.employeeB.token = await login(state.employeeB.phone, state.employeeB.password);
      run.save();
      L.expectEq('restored', [a.status, one(`SELECT status FROM users WHERE phone = '${state.employeeB.phone}'`).status], [200, 'active']);
      return { api: 'suspend 200 → the employee\'s token 401; activate 200 → signs in again', sql: 'suspended with 0 tokens, then active' };
    });

    // ------------------------------------------------ S8 Super Admin
    await step('S8.1', 'Super Admin signs in again: password, then the authenticator code', async () => {
      const { token, step: used } = await adminLogin();
      state.adminToken = token;
      run.save();
      const db = one(`SELECT two_factor_last_used_step::bigint AS step FROM users WHERE email = '${smoke.SUPER_ADMIN_EMAIL}'`);
      L.expectEq('the code\'s step recorded (no replay)', Number(db.step), used);
      return { api: 'POST auth/login 202 → POST auth/two-factor/challenge 200', sql: `two_factor_last_used_step = ${used}` };
    });

    await step('S8.2', 'Dashboard: the platform\'s figures = SQL', async () => {
      const d = (await api('GET', '/admin/dashboard', { token: state.adminToken })).json.data.dashboard;
      const db = one(`SELECT count(*)::int AS total, count(*) FILTER (WHERE status = 'active')::int AS active FROM factories WHERE deleted_at IS NULL`);
      L.expectEq('factories', [d.factories.total, d.factories.active, d.subscriptions.trialing], [db.total, db.active, 1]);
      return { api: `GET admin/dashboard: factories ${JSON.stringify(d.factories)}, trialing ${d.subscriptions.trialing}`, sql: `factories ${db.total}, active ${db.active}` };
    });

    await step('S8.3', 'Record a subscription payment (idempotent); the owner is told', async () => {
      const k = key();
      const body = { amount: 150000, method: 'bank_transfer', reference: `FSC-A2-${RID}` };
      const r = await api('POST', `/admin/factories/${state.factoryId}/subscription/payments`, { token: state.adminToken, headers: { 'Idempotency-Key': k }, body });
      const again = await api('POST', `/admin/factories/${state.factoryId}/subscription/payments`, { token: state.adminToken, headers: { 'Idempotency-Key': k }, body });
      const db = rows(`SELECT amount::int AS amount, method, subscription_plan_id AS plan FROM subscription_payments WHERE factory_id = ${state.factoryId}`);
      L.expectEq('one payment', [r.status, again.status, db], [201, 201, [{ amount: 150000, method: 'bank_transfer', plan: state.planId }]]);
      await waitFor('subscription.payment_recorded to the owner, pushed', () => rows(`SELECT 1 FROM notifications WHERE notifiable_id = ${userId(state.owner.email)} AND type = 'subscription.payment_recorded'`).length === 1 && pushesTo('owner').includes('subscription.payment_recorded'));
      const audit = one(`SELECT count(*)::int AS n FROM audit_logs WHERE action = 'subscription_payment.recorded' AND factory_id = ${state.factoryId}`);
      L.expectEq('audit', audit.n, 1);
      return { api: 'POST admin/factories/{id}/subscription/payments 201; the same key again 201 (replayed, nothing new)', sql: '1 payment 150 000 bank transfer on plan FSC_START; audit subscription_payment.recorded; the owner notified and pushed (nobody else)' };
    });

    await step('S8.4', 'Platform revenue: the ledger and the dashboard = SQL', async () => {
      const ledger = await api('GET', '/admin/subscription-payments', { token: state.adminToken });
      const d = (await api('GET', '/admin/dashboard', { token: state.adminToken })).json.data.dashboard;
      const sum = one('SELECT coalesce(sum(amount), 0)::int AS s FROM subscription_payments').s;
      L.expectEq('ledger = dashboard = SQL', [ledger.json.data.totals.amount, d.payments_received.amount], [sum, sum]);
      return { api: `GET admin/subscription-payments totals ${ledger.json.data.totals.amount}; GET admin/dashboard payments_received ${d.payments_received.amount}`, sql: `Σ = ${sum}` };
    });

    await step('S8.5', 'A new plan price; the running term keeps its price', async () => {
      const r = await api('PATCH', `/admin/subscription-plans/${state.planId}`, { token: state.adminToken, body: { price: 160000 } });
      const db = one(`SELECT p.price::int AS plan, s.price::int AS term FROM subscription_plans p JOIN subscriptions s ON s.subscription_plan_id = p.id WHERE p.id = ${state.planId}`);
      L.expectEq('plan 160 000, term 150 000', [r.status, db.plan, db.term], [200, 160000, 150000]);
      return { api: 'PATCH admin/subscription-plans/{id} 200', sql: 'plan 160 000; the term keeps 150 000' };
    });

    await step('S8.6', 'Audit logs: platform entries in full, factory-internal ones withheld', async () => {
      const p = await api('GET', '/admin/audit-logs?scope=platform&per_page=100', { token: state.adminToken });
      const actions = p.json.data.items.map((x) => x.action);
      for (const a of ['subscription_plan.updated', 'subscription_payment.recorded', 'factory.created']) L.expectTrue(`platform ${a}`, actions.includes(a));
      const f = await api('GET', '/admin/audit-logs?scope=factory&per_page=100', { token: state.adminToken });
      const items = f.json.data.items;
      L.expectTrue('withheld', items.length > 0 && items.every((x) => x.details_withheld === true && x.metadata === null && x.actor?.name == null));
      const leaked = JSON.stringify(f.json.data).includes(state.customer.phone) || JSON.stringify(f.json.data).includes('Malika');
      L.expectEq('no customer name or phone', leaked, false);
      return { api: `scope=platform: ${actions.length} entries with details; scope=factory: ${items.length} entries, all withheld`, sql: `${one('SELECT count(*)::int AS n FROM audit_logs').n} audit entries` };
    });

    await step('S8.7', 'Suspend the factory: hidden from the directory, the staff refused; activate: back', async () => {
      const near = async () => ((await api('GET', `/factories/nearby?latitude=${GEO.latitude}&longitude=${GEO.longitude}`, { token: state.customer.token })).json.data.factories ?? []).map((f) => f.id);
      const s = await api('POST', `/admin/factories/${state.factoryId}/suspend`, { token: state.adminToken, body: { reason: 'Final System Check: suspension' } });
      const hidden = await near();
      const owner = await api('GET', '/organization/orders', { token: O() });
      const emp = await api('GET', '/notifications', { token: A() });
      L.expectEq('suspended: hidden, the owner and the employee refused with the reason (C2)',
        [s.status, hidden.includes(state.factoryId), owner.status, owner.json?.code, emp.status, emp.json?.code], [200, false, 403, 'factory_suspended', 403, 'factory_suspended']);
      const a = await api('POST', `/admin/factories/${state.factoryId}/activate`, { token: state.adminToken, body: { reason: 'Final System Check: activation' } });
      const back = await near();
      const ownerBack = await api('GET', '/organization/orders', { token: O() });
      L.expectEq('active again (the same sessions work)', [a.status, back.includes(state.factoryId), ownerBack.status], [200, true, 200]);
      const audit = rows(`SELECT action FROM audit_logs WHERE action IN ('factory.suspended', 'factory.activated') ORDER BY id`).map((r) => r.action);
      L.expectEq('audit', audit, ['factory.suspended', 'factory.activated']);
      return { api: `suspend 200 → nearby without it, owner GET organization/orders 403 factory_suspended (${owner.json?.message ?? ''}), employee GET notifications 403 factory_suspended; activate 200 → listed, the owner's token works again`, sql: 'audit factory.suspended, factory.activated' };
    });

    // ------------------------------------------------ S9
    await step('S9.3', 'Tenant isolation: another factory\'s owner gets 404', async () => {
      const other = { phone: phone('99', 6), password: L.randomPassword('Oth') };
      const f = await api('POST', '/admin/factories', { token: state.adminToken, body: { display_name: 'FSC Boshqa Korxona', legal_name: 'FSC Boshqa MCHJ', phone: '+998712001020', city: 'Toshkent', subscription_plan_id: state.planId,
        owner: { first_name: 'Boshqa', last_name: 'Ega', phone: other.phone, password: other.password, password_confirmation: other.password } } });
      L.expectEq('second factory', f.status, 201);
      const t = await login(other.phone, other.password);
      const o = await api('GET', `/organization/orders/${id()}`, { token: t });
      const c = await api('GET', `/organization/customers/${state.appCustomerId}`, { token: t });
      const p = await api('POST', `/organization/orders/${state.orderC.id}/payments`, { token: t, headers: { 'Idempotency-Key': key() }, body: { amount: 1000, method: 'cash' } });
      L.expectEq('404 everywhere, nothing recorded', [o.status, c.status, p.status, orderRow(state.orderC.id).paid], [404, 404, 404, 0]);
      return { api: `GET order ${o.status}, GET customer ${c.status}, POST payment ${p.status}`, sql: 'order C unpaid' };
    });

    await step('X1', 'G4: 120 requests a minute per user — the 121st is refused with Retry-After', async () => {
      const u = { phone: phone('95', 7), password: L.randomPassword('Rat') };
      const reg = await api('POST', '/auth/register', { body: { name: 'Rate Probe', phone: u.phone, password: u.password, password_confirmation: u.password } });
      const token = reg.json.data.token.access_token;
      const codes = [];
      let retryAfter = null;
      const t0 = Date.now();
      for (let i = 0; i < 125; i++) {
        const r = await api('GET', '/auth/me', { token });
        codes.push(r.status);
        if (r.status === 429 && retryAfter === null) retryAfter = r.headers['retry-after'];
      }
      const ok = codes.filter((c) => c === 200).length;
      const firstRefused = codes.indexOf(429) + 1;
      L.expectEq('120 answered, then 429', [ok, firstRefused, codes.slice(120).every((c) => c === 429)], [120, 121, true]);
      L.expectTrue('Retry-After', Number(retryAfter) > 0);
      return { api: `125 × GET auth/me in ${Date.now() - t0} ms: 120 × 200, request ${firstRefused} and later 429, Retry-After ${retryAfter} s`, note: 'a probe account of its own; the journey\'s users never reached the limit' };
    });

    await step('S9.4', 'Sign out: the sessions end on the server', async () => {
      const tokensOf = (uid) => one(`SELECT count(*)::int AS n FROM personal_access_tokens WHERE tokenable_id = ${uid}`).n;
      const who = [['customer', state.customer.token, userId(state.customer.phone)], ['owner', O(), userId(state.owner.email)], ['employee A', A(), userId(state.employeeA.phone)], ['Super Admin', state.adminToken, userId(smoke.SUPER_ADMIN_EMAIL)]];
      const out = [];
      for (const [label, token, uid] of who) {
        const before = tokensOf(uid);
        const r = await api('POST', '/auth/logout', { token });
        const me = await api('GET', '/auth/me', { token });
        const devices = one(`SELECT count(*)::int AS n FROM device_tokens WHERE user_id = ${uid}`).n;
        L.expectEq(`${label}`, [r.status, me.status, before - tokensOf(uid)], [200, 401, 1]);
        out.push(`${label}: logout 200, then 401; tokens ${before} → ${before - 1}; devices left ${devices}`);
      }
      return { api: out.join('; ') };
    });

    // ------------------------------------------------ the stack around the journey
    await step('X2', 'Queue worker, scheduler and persistent connections after the journey', async () => {
      const failedJobs = one('SELECT count(*)::int AS n FROM failed_jobs').n;
      const hb = spawnSync('docker', ['exec', C.scheduler, 'php', 'artisan', 'ops:heartbeat'], { encoding: 'utf8' });
      const infra = spawnSync('docker', ['exec', C.app, 'php', 'artisan', 'infra:check'], { encoding: 'utf8' });
      L.expectEq('no failed jobs; heartbeat sent; infra:check ok', [failedJobs, /heartbeat sent/.test(hb.stdout + hb.stderr), infra.status], [0, true, 0]);
      // The application's own connections (role carpet; the check's SQL uses the admin role): PHP-FPM
      // workers keep theirs (DB_PERSISTENT), the queue worker and the scheduler are long-running.
      const conn = one(`SELECT count(*)::int AS now, count(*) FILTER (WHERE backend_start < '${startedAt.toISOString()}')::int AS kept
        FROM pg_stat_activity WHERE usename = 'carpet' AND datname = 'carpet'`);
      L.expectTrue(`connections from before the journey still open: ${JSON.stringify(conn)}`, conn.kept > 0);
      // 60 requests with nothing else touching the database: far fewer new sessions than requests.
      const t = await login(state.owner.email, state.owner.password);
      const before = sessions();
      for (let i = 0; i < 60; i++) L.expectEq('auth/me', (await api('GET', '/auth/me', { token: t })).status, 200);
      const opened = sessions() - before;
      L.expectTrue(`60 requests opened ${opened} database sessions`, opened < 15);
      await api('POST', '/auth/logout', { token: t });
      const pushed = pushes().length;
      return { api: `${stats.count} API requests through Caddy in all`, sql: `failed_jobs 0; ${pushed} push.sent lines in the queue container; the application role's connections: ${conn.now} open, ${conn.kept} of them since before the journey; 60 more requests opened ${opened} new sessions (persistent connections)`,
        note: `ops:heartbeat: ${(hb.stdout || '').trim().split('\n').slice(-1)[0]}; infra:check: ${(infra.stdout || '').trim().split('\n').join(' | ').slice(0, 400)}` };
    });
  } catch (e) {
    failed = true;
  } finally {
    // Every response the edge served during the journey (nginx JSON access log) and the server's errors.
    const since = startedAt.toISOString();
    const nginx = spawnSync('docker', ['logs', '--since', since, C.nginx], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
    const edge = {};
    for (const line of `${nginx.stdout}\n${nginx.stderr}`.split('\n')) {
      if (!line.startsWith('{')) continue;
      try {
        const j = JSON.parse(line);
        if (String(j.path || '').startsWith('/api/')) edge[j.status] = (edge[j.status] || 0) + 1; // not the container's own /up health checks
      } catch { /* not JSON */ }
    }
    const errors = {};
    for (const s of ['app', 'queue', 'scheduler']) {
      const out = spawnSync('docker', ['logs', '--since', since, C[s]], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
      errors[s] = `${out.stdout}\n${out.stderr}`.split('\n').filter((l) => /"level_name":"(ERROR|CRITICAL|ALERT|EMERGENCY)"/.test(l)).map((l) => l.slice(0, 300));
    }
    const summary = { client: stats, edge, serverErrors: errors };
    fs.writeFileSync(path.join(runDir, 'statuses.json'), JSON.stringify(summary, null, 1));
    console.log(`client: ${stats.count} responses ${JSON.stringify(stats.byStatus)}; 5xx/429: ${JSON.stringify(stats.server)}`);
    console.log(`edge (nginx): ${JSON.stringify(edge)}`);
    for (const [s, list] of Object.entries(errors)) console.log(`${s}: ${list.length} error log lines${list.length ? '\n  ' + list.slice(0, 5).join('\n  ') : ''}`);
  }
  process.exit(failed ? 1 : 0);
})();
