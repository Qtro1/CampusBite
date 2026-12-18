# CampusBite — Test Report

Run the test suite from the repository root with `php tests/run_tests.php`. It creates isolated temporary SQLite databases and exercises both domain services and the live PHP HTTP API.

| Case | Expected result |
|---|---|
| TC-01 | Seeded menu items are returned |
| TC-02 | The 12:15–12:30 pickup slot is shown full at 5/5 |
| CR-02 | An order for a full slot returns HTTP 409 |
| TC-03 | Creating an order decrements requested stock atomically |
| TC-04 | Repeating successful payment verification remains `SUCCEEDED` |
| TC-05 | Moving an order to READY creates an SMS with its pickup code |
| TC-06 | Repeated outbox send attempts do not create duplicate SMS records |
| TC-07 | A declined payment returns reserved stock |
| E2E-01 | Live HTTP health endpoint responds |
| E2E-02 | Menu and open pickup slots load over HTTP |
| E2E-03 | HTTP checkout creates a pending order and payment reference |
| E2E-04 | HTTP payment verification confirms the order |

The runner reports individual PASS/FAIL lines and exits non-zero if any case fails. The suite does not mutate `data/campusbite.sqlite`.
