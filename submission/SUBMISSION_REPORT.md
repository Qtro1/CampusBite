# CampusBite — Project Submission Report

**Team:** Alpha  
**Project:** Week 10 — Campus Canteen Pre-Ordering System  
**Stack:** PHP 8, SQLite, HTML, CSS, vanilla JavaScript

## Problem and solution

Students lose time queuing at busy campus food stalls, while vendors have difficulty organizing peak lunch orders. CampusBite provides a menu with live stock, a scheduled pickup reservation, and a vendor queue. A student can reserve dishes for a 15-minute window, simulate payment, and collect the order using a unique pickup code.

## Implemented functionality

- **Menu and inventory:** Vendor-grouped items show their price and stock. Stock changes happen within an SQLite `BEGIN IMMEDIATE` transaction, and stale/insufficient requests return HTTP 409.
- **Pickup capacity:** Lunch windows are 15 minutes long with a five-order capacity. The seeded 12:15–12:30 window is intentionally full. An order reserves one place atomically with its stock.
- **Payments:** A local Paystack sandbox simulator supports card and mobile-money channels. Payment references are idempotently verified; webhook and uncertain-connection re-sync paths are available. No live provider credentials or real charges are used. Failed payments release the order's stock and slot.
- **Kitchen queue and SMS:** Paid orders progress through `CONFIRMED`, `PREPARING`, `READY`, and `PICKED_UP`. Marking READY inserts a unique outbox record with the order's four-digit pickup code.
- **Audit and reset:** The UI shows inventory, payment references, and the SMS outbox. Reset restores seeded menu, inventory, and slot capacity.

## Data model

`students` owns `orders`; an order references a `pickup_slots` row and contains `order_items`; each order has one `payments` record and at most one `sms_outbox` record. Item names and prices are snapshotted on order lines. Foreign keys, CHECK constraints, unique references, and indexes support integrity and common lookups.

## Run and verify

```sh
php -S 127.0.0.1:8080
php tests/run_tests.php
```

Requires PHP 8+ and `pdo_sqlite`. See `TEST_REPORT.md` for test coverage and `DEMO_SCRIPT.md` for the demonstration sequence.

## Scope and limitations

The app is a self-contained classroom demo with one seeded student account and simulated payments/SMS. It does not collect credentials, integrate with a production provider, or implement identity authentication. A production deployment should add authenticated student/vendor accounts, CSRF protections, secrets management, provider signature verification, privacy/retention policies, monitoring, and deployment-specific database backups.
