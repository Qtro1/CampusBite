# CampusBite

CampusBite is a campus canteen pre-ordering demo for Team Alpha's Week 10 project. It uses PHP 8, SQLite, and a dependency-free web frontend.

## Features

- Browse vendor dishes with live stock counts.
- Place orders against 15-minute lunch pickup slots. Reservations are made atomically, and the 12:15–12:30 demo slot starts full (5/5).
- Simulate Paystack sandbox card and mobile-money payments, webhooks, interrupted checkout, and idempotent payment re-sync.
- Move confirmed orders through the kitchen queue. Marking an order READY emits one pickup SMS containing its unique four-digit code.
- Inspect the SMS outbox and payment audit, and reset the demo data.

Payments and SMS are simulated locally: no real payment or messaging credentials or external requests are used.

## Requirements

- PHP 8.0+ with `pdo_sqlite` enabled
- A browser

## Run locally

From the repository root:

```sh
php -S 127.0.0.1:8080
```

Open [http://127.0.0.1:8080](http://127.0.0.1:8080). The SQLite database is created at `data/campusbite.sqlite` on first request. Set `CAMPUSBITE_DB=/path/to/file.sqlite` to use another database file.

With XAMPP, place the folder under `htdocs` and open its URL. The included `.htaccess` files route `/api/*` requests to the REST API.

## Automated tests

```sh
php tests/run_tests.php
```

The test runner uses a temporary database and starts a local HTTP server for end-to-end checks; it does not alter the demo database.

## REST API

All responses are JSON. Errors have the form `{"error":"...","code":"..."}`.

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/menu` | List menu items and stock |
| GET | `/api/slots?date=YYYY-MM-DD` | List slot capacity and remaining places |
| GET | `/api/orders` | List demo-student orders |
| POST | `/api/orders` | Reserve stock and a slot and create a pending payment |
| PATCH | `/api/orders/{id}/status` | Advance an order through kitchen statuses |
| POST | `/api/payments/verify` | Verify or re-sync a sandbox payment |
| POST | `/api/payments/webhook` | Simulate a Paystack webhook |
| GET | `/api/sms-outbox` | Inspect sent pickup alerts |
| POST | `/api/demo/reset` | Restore the seeded demo dataset |

`POST /api/orders` accepts `{"items":[{"menu_item_id":1,"quantity":2}],"slot_id":1,"channel":"card"}`. Use `mobile_money` for the other sandbox channel. Payment verification accepts a `reference` and optional `result` (`success` or `failed`); omitting `result` simulates an uncertain connection and leaves the payment available for re-sync.

## Project layout

```text
index.php                         Student, vendor, and audit UI
assets/css/styles.css             Responsive styles
assets/js/api.js                  REST client
assets/js/app.js                  UI state and interactions
api/index.php                     REST router
src/                              Database and domain services
database/schema.sql               Relational schema
tests/run_tests.php               Unit-style and live HTTP checks
submission/                       Report, test report, demo script, slides outline
```

## Demo

The seeded demo student is Ama Mensah (ama@example.test). Menu data, payment responses, and SMS delivery are simulated for classroom demonstration only. See `submission/DEMO_SCRIPT.md` for a guided walkthrough.
