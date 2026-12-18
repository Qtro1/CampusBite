<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#153b2a">
  <title>CampusBite — Fresh food, right on time</title>
  <link rel="stylesheet" href="assets/css/styles.css">
  <script src="assets/js/api.js" defer></script>
  <script src="assets/js/app.js" defer></script>
</head>
<body>
  <header class="topbar">
    <a class="brand" href="#" aria-label="CampusBite home"><span class="brand-mark">C</span><span>Campus<span class="brand-accent">Bite</span><small>Campus food, on your time</small></span></a>
    <div class="student-chip"><span class="avatar">AM</span><span><strong>Ama Mensah</strong><small>Student account</small></span></div>
  </header>

  <main>
    <section class="hero">
      <div class="hero-copy">
        <p class="eyebrow">YOUR CAMPUS, SERVED FRESH</p>
        <h1>Skip the line.<br><em>Savor the break.</em></h1>
        <p>Order from your favorite campus kitchens and pick up when it suits you.</p>
        <a class="hero-link" href="#menu">Explore today's menu <span aria-hidden="true">↓</span></a>
      </div>
      <div class="hero-note"><span class="note-icon">✳</span><span><strong>Made for your lunch break</strong><small>15-minute pickup windows · Freshly prepared</small></span></div>
    </section>

    <nav class="tabs" aria-label="CampusBite sections">
      <button class="tab active" data-view="student" type="button">Student Menu & Checkout</button>
      <button class="tab" data-view="orders" type="button">My Orders <span class="tab-count" id="order-count">0</span></button>
      <button class="tab" data-view="kitchen" type="button">Vendor Kitchen Queue</button>
      <button class="tab" data-view="audit" type="button">Stock, SMS & Payment Audit</button>
    </nav>

    <div id="notice" class="notice" role="status" hidden></div>
    <section class="view active" id="view-student">
      <div class="section-heading" id="menu"><div><p class="eyebrow" id="today-service">LUNCH SERVICE</p><h2>Today's menu</h2></div><span class="open-label"><i></i> Kitchens open</span></div>
      <div class="student-layout">
        <div>
          <div class="filter-row"><span>Fresh from campus kitchens</span><button id="refresh-menu" class="text-button" type="button">↻ Refresh stock</button></div>
          <div id="menu-grid" class="menu-grid" aria-live="polite"></div>
        </div>
        <aside class="checkout-card">
          <div class="card-title"><div><p class="eyebrow">YOUR ORDER</p><h3>Lunch cart <span id="cart-count" class="cart-count">0</span></h3></div><span class="cart-emoji">▤</span></div>
          <div id="cart-items" class="cart-items"><p class="empty-state">Your cart is hungry. Add something delicious.</p></div>
          <label class="field-label" for="pickup-slot">Pickup time</label>
          <select id="pickup-slot"><option value="">Loading pickup windows…</option></select>
          <label class="field-label" for="payment-channel">Payment method</label>
          <select id="payment-channel"><option value="card">Card · Paystack sandbox</option><option value="mobile_money">Mobile Money · Paystack sandbox</option></select>
          <label class="check-row"><input id="simulate-drop" type="checkbox"><span>Simulate Wi-Fi drop after checkout</span></label>
          <div class="total-row"><span>Total</span><strong id="cart-total">GH₵ 0.00</strong></div>
          <button id="checkout-button" class="button button-primary full-width" type="button" disabled>Continue to sandbox checkout <span>→</span></button>
          <p class="fine-print">Secure sandbox simulation · No real payment is made</p>
        </aside>
      </div>
    </section>

    <section class="view" id="view-orders">
      <div class="section-heading"><div><p class="eyebrow">YOUR CAMPUSBITE HISTORY</p><h2>My orders</h2></div><button class="button button-light refresh-orders" type="button">↻ Refresh</button></div>
      <div id="orders-list" class="stack-list"></div>
    </section>

    <section class="view" id="view-kitchen">
      <div class="section-heading"><div><p class="eyebrow">VENDOR VIEW</p><h2>Kitchen queue</h2></div><button class="button button-light refresh-orders" type="button">↻ Refresh queue</button></div>
      <p class="section-intro">Confirmed orders move from preparing to ready. The pickup SMS is created once when an order is marked ready.</p>
      <div id="kitchen-list" class="stack-list"></div>
    </section>

    <section class="view" id="view-audit">
      <div class="section-heading"><div><p class="eyebrow">DEMO OPERATIONS</p><h2>Stock, SMS & payment audit</h2></div><button id="reset-demo" class="button button-danger" type="button">Reset demo data</button></div>
      <div class="audit-grid">
        <article class="audit-card"><div class="audit-head"><span class="audit-icon">▦</span><div><h3>Live stock</h3><p>Inventory remaining by dish</p></div></div><div id="stock-audit" class="audit-table"></div></article>
        <article class="audit-card"><div class="audit-head"><span class="audit-icon">↗</span><div><h3>Payment ledger</h3><p>Paystack sandbox references and status</p></div></div><div id="payment-audit" class="audit-table"></div></article>
        <article class="audit-card audit-wide"><div class="audit-head"><span class="audit-icon">✉</span><div><h3>SMS outbox</h3><p>At-most-once pickup alerts</p></div></div><div id="sms-audit" class="audit-table"></div></article>
      </div>
    </section>
  </main>
  <footer><span class="footer-brand">CampusBite</span><span>Good food. Good timing. Great campus days.</span><span>Team Alpha · Week 10</span></footer>

  <dialog id="payment-dialog" class="payment-dialog">
    <form method="dialog" class="dialog-close-form"><button class="dialog-close" aria-label="Close">×</button></form>
    <div class="payment-symbol">✓</div>
    <p class="eyebrow">PAYSTACK SANDBOX</p>
    <h2>Complete your payment</h2>
    <p id="payment-summary" class="dialog-copy"></p>
    <div class="sandbox-actions">
      <button id="simulate-success" class="button button-primary full-width" type="button">Simulate successful payment</button>
      <button id="simulate-failure" class="button button-light full-width" type="button">Simulate declined payment</button>
      <button id="simulate-webhook" class="text-button" type="button">Simulate payment webhook instead</button>
    </div>
    <p class="fine-print">Sandbox only. This will not charge a real card or mobile wallet.</p>
  </dialog>
</body>
</html>
