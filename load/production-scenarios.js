import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter, Rate, Trend } from 'k6/metrics';

const baseUrl = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const uuid = () => 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
  const n = Math.floor(Math.random() * 16);
  return (c === 'x' ? n : ((n & 3) | 8)).toString(16);
});
const json = { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } };
const catalogLatency = new Trend('lab_catalog_duration', true);
const checkoutLatency = new Trend('lab_checkout_duration', true);
const webhookLatency = new Trend('lab_webhook_duration', true);
const crmLatency = new Trend('lab_crm_duration', true);
const erpLatency = new Trend('lab_erp_duration', true);
const checkoutSuccess = new Rate('lab_checkout_success');
const webhookSuccess = new Rate('lab_webhook_success');
const unexpectedResponses = new Counter('lab_unexpected_responses');

// Conservative default suitable for a lab on shared hosting. Scale one scenario at a time.
export const options = {
  scenarios: {
    catalog_reads: { executor: 'ramping-vus', exec: 'catalog', startVUs: 0, stages: [{ duration: '30s', target: 5 }, { duration: '60s', target: 10 }, { duration: '30s', target: 0 }] },
    checkouts: { executor: 'constant-arrival-rate', exec: 'checkout', startTime: '10s', rate: 1, timeUnit: '1s', duration: '90s', preAllocatedVUs: 3, maxVUs: 10 },
    crm_imports: { executor: 'constant-arrival-rate', exec: 'crmImport', startTime: '20s', rate: 1, timeUnit: '10s', duration: '80s', preAllocatedVUs: 2, maxVUs: 4 },
    erp_posts: { executor: 'constant-arrival-rate', exec: 'journal', startTime: '20s', rate: 1, timeUnit: '10s', duration: '80s', preAllocatedVUs: 2, maxVUs: 4 },
  },
  thresholds: { http_req_failed: ['rate<0.02'], http_req_duration: ['p(95)<1500'] },
};

export function catalog() {
  const response = http.get(`${baseUrl}/api/catalog?category=electronics&page=${(__ITER % 10) + 1}`);
  catalogLatency.add(response.timings.duration);
  const passed = check(response, { 'catalog returns 200': (r) => r.status === 200 });
  if (!passed) unexpectedResponses.add(1);
  sleep(Math.random() * 2 + 0.5);
}

export function checkout() {
  const payload = { customer_email: `buyer-${uuid()}@example.test`, idempotency_key: uuid(), lines: [{ product_id: (__ITER % 100) + 1, quantity: 1 }] };
  const response = http.post(`${baseUrl}/api/checkout`, JSON.stringify(payload), json);
  checkoutLatency.add(response.timings.duration);
  const passed = check(response, { 'checkout created': (r) => r.status === 201 });
  checkoutSuccess.add(response.status === 201);
  if (!passed) unexpectedResponses.add(1);
  if (response.status === 201) {
    const order = response.json();
    const webhook = http.post(`${baseUrl}/api/webhooks/payment`, JSON.stringify({ provider_event_id: uuid(), provider_payment_id: `pay-${uuid()}`, order_id: order.order_id, event_type: 'payment.succeeded' }), json);
    webhookLatency.add(webhook.timings.duration);
    const webhookPassed = check(webhook, { 'payment webhook accepted': (r) => r.status === 200 });
    webhookSuccess.add(webhook.status === 200);
    if (!webhookPassed) unexpectedResponses.add(1);
  }
}

export function crmImport() {
  const key = uuid();
  const response = http.post(`${baseUrl}/api/crm/leads/import`, JSON.stringify({ records: [{ external_id: `load-${key}`, email: `lead-${key}@example.test`, company: 'Load Company', stage: 'qualified' }] }), json);
  crmLatency.add(response.timings.duration);
  const passed = check(response, { 'CRM import queued': (r) => r.status === 202 });
  if (!passed) unexpectedResponses.add(1);
}

export function journal() {
  const response = http.post(`${baseUrl}/api/erp/journals`, JSON.stringify({ reference: `load-${uuid()}`, posted_on: '2026-11-26', description: 'Load-test journal', lines: [{ account_code: '1100-CASH', debit: 100, credit: 0 }, { account_code: '4000-SALES', debit: 0, credit: 100 }] }), json);
  erpLatency.add(response.timings.duration);
  const passed = check(response, { 'balanced journal created': (r) => r.status === 201 });
  if (!passed) unexpectedResponses.add(1);
}
