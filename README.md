# Production Scale Lab

This is an automated Laravel practice project for common high-traffic failure modes. It is deliberately not a product starter or a booking demo: every dataset is seeded and every scenario can run without logins, admin setup, client creation, or approvals.

## What it exercises

| Area | Production concern | Lab implementation |
| --- | --- | --- |
| High reads | catalog/list pages overload PHP and MySQL | indexed, paginated catalog plus versioned cache |
| E-commerce | buyers compete for finite stock | stable-order row locks, transactions, stock decrement, order lines |
| Duplicate clicks/retries | browser, gateway, or proxy repeats a POST | idempotency key with a database unique constraint |
| Payment callbacks | providers retry and callbacks may be out of order | unique provider event IDs, state transition, webhook audit table |
| CRM import | partners send duplicate and updated batches | bounded batch import and SQL `upsert` on external ID |
| ERP | financial postings must balance | double-entry validation and transactional journal insertion |
| Async side effects | email/webhooks must not be lost after commit | transactional outbox rows for a queue worker |
| Abuse/saturation | endpoints need different budgets | named rate limits per read/write/import/webhook class |
| Observability | operations need evidence | audit/outbox rows plus k6 latency/error thresholds |

The older `/events` booking exercise remains as one extra “last seat” example. Main workloads are under `/api`.

## Zero-manual local setup

```powershell
cd "C:\Users\ali\Documents\New project\booking-load-lab"
php artisan migrate:fresh --seed
php artisan serve
```

This creates 500 stocked products, 1,000 CRM leads, an event, all tables, indexes, and sample data. No account is required.

Install [k6](https://grafana.com/docs/k6/latest/set-up/install-k6/) once, then run:

```powershell
.\scripts\Run-LoadReport.ps1 -BaseUrl 'http://127.0.0.1:8000' -Label 'local-baseline'
```

The script simulates catalog readers, stock-constrained checkouts, payment callbacks, CRM imports, and ERP postings. Defaults are conservative: 5–10 readers, one checkout per second, and low-frequency imports/journals. It checks 2% errors and 1.5-second p95 latency.

## Automated experiments

Start every experiment from known state:

```powershell
php artisan migrate:fresh --seed
k6 run load/production-scenarios.js
```

- Remove an index in a disposable branch, seed more data, and compare p95 latency.
- Reduce a product to one unit, run concurrent checkouts, and confirm only one order wins.
- Resend one checkout idempotency key: exactly one order and stock decrement must exist.
- Resend one payment event ID: exactly one audit record and `paid` transition must exist.
- Send unbalanced ERP lines: receive 422 with no partial journal.
- Repeat CRM external IDs: rows update without duplicates.
- Replace simple cache flushing with versioned/tagged invalidation and compare catalog latency.
- Move outbox processing to a queued job, simulate worker downtime, and confirm committed messages remain.

## Hostinger shared-hosting deployment

Use a dedicated lab subdomain and separate MySQL database—not real customer data.

1. Upload the project outside `public_html`; point the subdomain document root to `booking-load-lab/public`.
2. Set production `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, and Hostinger MySQL `DB_*` values. Generate a new `APP_KEY`.
3. Run `php artisan migrate --force --seed`, then `php artisan config:cache route:cache view:cache` through SSH. Without SSH, use Hostinger's documented deployment route; never expose `.env` or the project root.
4. Verify `/up` and `/api/catalog` before load testing.
5. Get Hostinger approval for a controlled test. Run k6 from your own computer:

```powershell
.\scripts\Run-LoadReport.ps1 -BaseUrl 'https://lab.example.com' -Label 'hostinger-baseline'
```

Do not use unbounded virtual users on shared hosting. Stop for rising 5xx responses, rate-limit responses, account-limit warnings, or unacceptable p95 latency. Watch hPanel CPU, memory, I/O, entry processes, MySQL connections, and Laravel logs; increase one scenario at a time.

Each run writes an ignored `reports/` folder with a readable Markdown report, k6's JSON summary, and a raw JSON time series. The report includes total requests, failure/check rates, p90/p95/p99 latency, server wait time, connection time, each business flow's latency, and unexpected responses. Compare the exact report timestamps with hPanel resource charts.

## What production adds

The lab minimizes setup. Real systems still need authentication/authorization, CSRF/browser-session handling where relevant, payment-provider HMAC verification and IP policy, real payment SDKs, Redis for shared cache/rate limits/queues, durable queue workers, backups, alerts, tracing, database replicas, object storage/CDN, and a dedicated load-test environment. Shared hosting is excellent for learning application behavior, but it is not horizontally scaled infrastructure.
