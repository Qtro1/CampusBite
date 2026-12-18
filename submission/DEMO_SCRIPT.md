# CampusBite — Demonstration Script

## Before the demo

1. Start the PHP server with `php -S 127.0.0.1:8080`.
2. Open `http://127.0.0.1:8080` in a desktop browser.
3. If you need a clean state, use **Stock, SMS & Payment Audit → Reset demo data**. The reset restores the 12:15–12:30 window to 5/5 full.

## Walkthrough

1. **Browse:** Show vendor dishes, prices, and stock on Student Menu & Checkout.
2. **Capacity guard:** Open pickup time choices and point out that 12:15–12:30 is disabled as full. Add a dish and select an available window.
3. **Sandbox checkout:** Choose Card or Mobile Money and continue. Simulate a successful payment. Explain that this is a local sandbox and no real payment is made.
4. **Connection recovery:** Create another order with “Simulate Wi-Fi drop after checkout” selected. In My Orders, use Verify / Re-sync payment, then simulate payment completion.
5. **Kitchen:** In Vendor Kitchen Queue, move the confirmed order to PREPARING and then READY. Show that the four-digit pickup code is included in the alert.
6. **Audit:** Open Stock, SMS & Payment Audit to show decremented inventory, the payment reference/status, and the single SMS outbox record.
7. **Reset:** Restore the demo data before handing over the application.

## Responsive check

Resize the browser to a narrow mobile width, confirm the tabs can scroll horizontally, and verify that menu cards and checkout stack without horizontal page overflow.
