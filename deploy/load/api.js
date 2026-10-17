// Load-test baseline of the API (Phase 16c, docs/operations/LOAD_TEST.md), k6.
//
//   k6 run -e TOKENS=tokens.json -e API=https://api.carpet.test/api/v1 deploy/load/api.js
//
// Four scenarios at once, through the TLS edge:
//  - customers: the signed-in app's reads (own orders, the badge, the
//    profile, the addresses, the account), stepped up in requests per
//    second (STEPS, default 25,50,100,150,200; STEP_SECONDS each);
//  - directory: the public factory list and a factory with its prices,
//    0.9 per second — the API allows 60 a minute per address on public
//    routes, signed in or not, and this generator is one address;
//  - orders: customers placing orders, 1 per second;
//  - staff: the organization app's reads, 4 per second.
// Requests are spread over the prepared accounts (deploy/load/prepare.php)
// so that none reaches the API's own limit of 120 requests a minute per
// user. Every request is tagged with its step: the summary has p95 per step.
import http from 'k6/http';
import { check } from 'k6';
import exec from 'k6/execution';
import { Counter } from 'k6/metrics';

const accounts = JSON.parse(open(__ENV.TOKENS));
const API = __ENV.API || 'https://api.carpet.test/api/v1';
const STEPS = (__ENV.STEPS || '25,50,100,150,200').split(',').map(Number);
const STEP_SECONDS = Number(__ENV.STEP_SECONDS || 60);
const RAMP_SECONDS = 10;
const TOTAL_SECONDS = STEPS.length * (STEP_SECONDS + RAMP_SECONDS);

const refused = new Counter('refused_by_rate_limit');

const stages = STEPS.flatMap((rate) => [
  { target: rate, duration: `${RAMP_SECONDS}s` },
  { target: rate, duration: `${STEP_SECONDS}s` },
]);

// One submetric per step (k6 keeps submetrics for thresholds only); the
// thresholds themselves never fail the run.
const perStep = {};
STEPS.forEach((rate) => {
  perStep[`http_req_duration{step:${rate}}`] = ['max>=0'];
  perStep[`http_req_failed{step:${rate}}`] = ['rate>=0'];
});

export const options = {
  scenarios: {
    customers: {
      executor: 'ramping-arrival-rate',
      exec: 'customer',
      startRate: 5,
      timeUnit: '1s',
      preAllocatedVUs: 100,
      maxVUs: 600,
      stages,
    },
    directory: {
      executor: 'constant-arrival-rate',
      exec: 'directory',
      rate: 9,
      timeUnit: '10s',
      duration: `${TOTAL_SECONDS}s`,
      preAllocatedVUs: 2,
      maxVUs: 10,
    },
    orders: {
      executor: 'constant-arrival-rate',
      exec: 'placeOrder',
      rate: 1,
      timeUnit: '1s',
      duration: `${TOTAL_SECONDS}s`,
      preAllocatedVUs: 5,
      maxVUs: 30,
    },
    staff: {
      executor: 'constant-arrival-rate',
      exec: 'staff',
      rate: 4,
      timeUnit: '1s',
      duration: `${TOTAL_SECONDS}s`,
      preAllocatedVUs: 10,
      maxVUs: 60,
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{scenario:customers}': ['p(95)<500'],
    ...perStep,
  },
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

/** The customers' step at this moment: the target rate of the stage being run. */
function currentStep() {
  const elapsed = exec.instance.currentTestRunDuration / 1000;
  const index = Math.min(STEPS.length - 1, Math.floor(elapsed / (STEP_SECONDS + RAMP_SECONDS)));

  return String(STEPS[index]);
}

function headers(token, extra = {}) {
  return { Authorization: `Bearer ${token}`, Accept: 'application/json', ...extra };
}

function request(method, path, token, { body = null, name = path, kind = 'read', extra = {} } = {}) {
  const response = http.request(method, `${API}/${path}`, body === null ? null : JSON.stringify(body), {
    headers: headers(token, body === null ? extra : { 'Content-Type': 'application/json', ...extra }),
    tags: { name, kind, step: currentStep() },
  });
  if (response.status === 429) refused.add(1);

  return response;
}

// The factories and their services, read once (as a customer: the public
// directory is limited per address, and every request here comes from one).
export function setup() {
  const token = accounts.customers[0];
  const list = http.get(`${API}/factories?per_page=50`, { headers: headers(token) });
  check(list, { 'directory answers': (r) => r.status === 200 });
  const factories = [];
  for (const item of list.json('data.items') || []) {
    const detail = http.get(`${API}/factories/${item.id}`, { headers: headers(token) });
    const services = (detail.json('data.factory.services') || []).filter((s) => s.price !== null && s.price !== undefined);
    if (services.length > 0 && item.is_accepting_orders !== false) factories.push({ id: item.id, services });
  }
  if (factories.length === 0) exec.test.abort('no factory with priced services to order from');

  return { factories };
}

function pick(list, index) {
  return list[index % list.length];
}

// The signed-in app's reads: what the tabs and the badge load.
const CUSTOMER_READS = [
  ['customer/orders', 6],
  ['notifications/unread-count', 5],
  ['customer/profile', 3],
  ['customer/addresses', 3],
  ['auth/me', 3],
];
const CUSTOMER_MIX = CUSTOMER_READS.flatMap(([path, weight]) => Array(weight).fill(path));

export function customer() {
  const n = exec.scenario.iterationInTest;
  const path = CUSTOMER_MIX[n % CUSTOMER_MIX.length];
  const response = request('GET', path, pick(accounts.customers, n), { name: `GET /${path}` });
  check(response, { 'customer read 200': (r) => r.status === 200 });
}

export function directory(data) {
  const n = exec.scenario.iterationInTest;
  const token = pick(accounts.customers, n);
  const response = n % 2 === 0
    ? request('GET', 'factories', token, { name: 'GET /factories' })
    : request('GET', `factories/${pick(data.factories, n).id}`, token, { name: 'GET /factories/{id}' });
  check(response, { 'directory read 200': (r) => r.status === 200 });
}

function itemFor(service) {
  if (service.pricing_unit === 'sqm') return { service_id: service.id, length: '2.5', width: '1.6' };
  if (service.pricing_unit === 'piece') return { service_id: service.id, quantity: '1' };

  return { service_id: service.id };
}

export function placeOrder(data) {
  const n = exec.scenario.iterationInTest;
  // Customers from the end of the list, so their order limit (10 a minute)
  // and their read budget stay apart.
  const token = accounts.customers[accounts.customers.length - 1 - (n % accounts.customers.length)];
  const factory = pick(data.factories, n);
  const response = request('POST', `customer/factories/${factory.id}/orders`, token, {
    name: 'POST /customer/factories/{id}/orders',
    kind: 'write',
    body: { items: [itemFor(factory.services[0])], customer_note: 'Load test' },
    extra: { 'Idempotency-Key': `load-${exec.vu.idInTest}-${n}-${Date.now()}` },
  });
  check(response, { 'order placed 201': (r) => r.status === 201 });
}

// What each demo staff account may read (DemoDataSeeder's permissions).
const STAFF_READS = {
  'owner@demo.local': ['organization/orders', 'organization/dashboard', 'organization/customers'],
  'employee.a@demo.local': ['organization/orders'],
  'employee.b@demo.local': ['organization/payments'],
  'employee.c@demo.local': ['organization/customers'],
};

export function staff() {
  const n = exec.scenario.iterationInTest;
  const member = pick(accounts.staff, n);
  const path = pick(STAFF_READS[member.email] || ['organization/orders'], Math.floor(n / accounts.staff.length));
  const response = request('GET', path, member.token, { name: `GET /${path}` });
  check(response, { 'staff read 200': (r) => r.status === 200 });
}
