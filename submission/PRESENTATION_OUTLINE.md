# CampusBite — Presentation Outline

1. **The problem:** Peak-time canteen queues reduce students' usable break time and make order hand-off difficult.
2. **Our solution:** Browse campus stalls, pre-order, reserve a pickup window, pay in a sandbox, and collect by code.
3. **Student experience:** Live stock, cart, available 15-minute windows, card/mobile-money choices, and payment recovery.
4. **Vendor experience:** A simple kitchen queue moves paid orders through preparation and ready-for-pickup.
5. **Reliability:** SQLite immediate transactions protect both stock and slot capacity; unique payment references/outbox rows support idempotency.
6. **Architecture:** Responsive browser UI → PHP JSON REST API → domain services → relational SQLite schema.
7. **Demo and testing:** Show the full slot, successful checkout, Wi-Fi-drop recovery, READY SMS, audit panels, and automated test run.
8. **Future work:** Authenticated roles, real provider integrations and webhook signing, production SMS, stronger privacy controls, and deployment monitoring.
