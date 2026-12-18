(() => {
  const $ = (selector) => document.querySelector(selector);
  const money = (cents) => `GH₵ ${(Number(cents) / 100).toFixed(2)}`;
  const state = { menu: [], slots: [], cart: new Map(), pendingPayment: null, orders: [] };
  const foodIcons = ['🍛', '🥗', '🌯', '🍌', '🧋'];
  $('#today-service').textContent = `${new Intl.DateTimeFormat(undefined, { weekday: 'long' }).format(new Date()).toUpperCase()} LUNCH SERVICE`;

  function notify(message, error = false) {
    const notice = $('#notice');
    notice.textContent = message;
    notice.classList.toggle('error', error);
    notice.hidden = false;
    window.clearTimeout(notify.timeout);
    notify.timeout = window.setTimeout(() => { notice.hidden = true; }, 5000);
  }

  async function loadMenu() {
    const payload = await CampusBiteApi.menu();
    state.menu = payload.items;
    renderMenu();
    renderCart();
    renderStock();
  }

  async function loadSlots() {
    const payload = await CampusBiteApi.slots();
    state.slots = payload.slots;
    const select = $('#pickup-slot');
    const previous = select.value;
    select.innerHTML = '<option value="">Choose a pickup window</option>';
    state.slots.forEach((slot) => {
      const option = document.createElement('option');
      option.value = slot.id;
      const full = Number(slot.remaining) === 0;
      option.textContent = `${slot.starts_at}–${slot.ends_at} · ${slot.remaining}/${slot.capacity} places${full ? ' · Full' : ''}`;
      option.disabled = full;
      select.append(option);
    });
    if ([...select.options].some((option) => option.value === previous && !option.disabled)) select.value = previous;
  }

  function renderMenu() {
    const grid = $('#menu-grid');
    grid.replaceChildren();
    state.menu.forEach((item, index) => {
      const card = document.createElement('article');
      card.className = 'menu-card';
      const stock = Number(item.stock);
      const stockClass = stock === 0 ? 'out' : stock <= 3 ? 'low' : '';
      const stockText = stock === 0 ? 'Sold out' : `${stock} left`;
      card.innerHTML = `<div class="food-art art-${index % 5}" aria-hidden="true">${foodIcons[index % foodIcons.length]}</div>
        <div class="food-info"><p class="vendor-name"></p><h3></h3><p class="food-description"></p>
          <div class="food-bottom"><strong class="food-price">${money(item.price_cents)}</strong><span class="stock-label ${stockClass}">${stockText}</span></div>
          <button class="add-button" type="button" ${stock === 0 ? 'disabled' : ''}>＋ Add to cart</button></div>`;
      card.querySelector('.vendor-name').textContent = item.vendor;
      card.querySelector('h3').textContent = item.name;
      card.querySelector('.food-description').textContent = item.description;
      card.querySelector('.add-button').addEventListener('click', () => addToCart(item.id));
      grid.append(card);
    });
  }

  function addToCart(id) {
    const current = state.cart.get(Number(id)) || 0;
    const item = state.menu.find((entry) => Number(entry.id) === Number(id));
    if (item && current < Number(item.stock)) state.cart.set(Number(id), current + 1);
    renderCart();
  }

  function renderCart() {
    const container = $('#cart-items');
    container.replaceChildren();
    let count = 0;
    let total = 0;
    const entries = [...state.cart.entries()];
    if (!entries.length) {
      const empty = document.createElement('p');
      empty.className = 'empty-state';
      empty.textContent = 'Your cart is hungry. Add something delicious.';
      container.append(empty);
    }
    entries.forEach(([id, quantity]) => {
      const item = state.menu.find((entry) => Number(entry.id) === id);
      if (!item) return;
      count += quantity;
      total += Number(item.price_cents) * quantity;
      const row = document.createElement('div');
      row.className = 'cart-line';
      const info = document.createElement('div');
      const name = document.createElement('strong');
      name.textContent = item.name;
      const controls = document.createElement('div');
      controls.className = 'quantity-control';
      const minus = document.createElement('button');
      minus.type = 'button'; minus.textContent = '−'; minus.setAttribute('aria-label', `Remove one ${item.name}`);
      minus.addEventListener('click', () => changeQuantity(id, -1));
      const amount = document.createElement('span'); amount.textContent = `Qty ${quantity}`;
      const plus = document.createElement('button');
      plus.type = 'button'; plus.textContent = '+'; plus.setAttribute('aria-label', `Add one ${item.name}`);
      plus.disabled = quantity >= Number(item.stock);
      plus.addEventListener('click', () => changeQuantity(id, 1));
      controls.append(minus, amount, plus);
      info.append(name, controls);
      const price = document.createElement('span'); price.textContent = money(Number(item.price_cents) * quantity);
      row.append(info, price);
      container.append(row);
    });
    $('#cart-count').textContent = String(count);
    $('#cart-total').textContent = money(total);
    $('#checkout-button').disabled = count === 0;
  }

  function changeQuantity(id, difference) {
    const next = (state.cart.get(id) || 0) + difference;
    if (next <= 0) state.cart.delete(id);
    else state.cart.set(id, next);
    renderCart();
  }

  async function checkout() {
    const slotId = Number($('#pickup-slot').value);
    if (!slotId) return notify('Choose an available pickup time first.', true);
    const items = [...state.cart].map(([menu_item_id, quantity]) => ({ menu_item_id, quantity }));
    try {
      const payload = await CampusBiteApi.createOrder({ items, slot_id: slotId, channel: $('#payment-channel').value });
      state.pendingPayment = payload.order;
      state.cart.clear();
      await Promise.all([loadMenu(), loadSlots(), loadOrders()]);
      const order = payload.order;
      if ($('#simulate-drop').checked) {
        notify(`Wi-Fi drop simulated. Order #${order.id} is saved; re-sync its payment in My Orders.`);
        $('.tab[data-view="orders"]').click();
      } else {
        $('#payment-summary').textContent = `Order #${order.id} · ${money(order.total_cents)} · Reference ${order.payment.reference}`;
        $('#payment-dialog').showModal();
      }
    } catch (error) {
      notify(error.message, true);
      await Promise.all([loadMenu(), loadSlots()]);
    }
  }

  async function settlePayment(result, viaWebhook = false) {
    const order = state.pendingPayment;
    if (!order) return;
    try {
      if (viaWebhook) await CampusBiteApi.webhook(order.payment.reference, 'success');
      else await CampusBiteApi.verifyPayment(order.payment.reference, result);
      $('#payment-dialog').close();
      state.pendingPayment = null;
      notify(result === 'failed' ? 'Payment declined. Reserved stock and the pickup place were released.' : 'Payment confirmed. Your kitchen order is in the queue.');
      await Promise.all([loadMenu(), loadSlots(), loadOrders(), loadAudit()]);
      $('.tab[data-view="orders"]').click();
    } catch (error) {
      notify(error.message, true);
    }
  }

  async function loadOrders() {
    const payload = await CampusBiteApi.orders();
    state.orders = payload.orders;
    $('#order-count').textContent = String(payload.orders.length);
    renderOrders();
    renderKitchen();
    renderPayments();
  }

  function orderCard(order, kitchen = false) {
    const card = document.createElement('article');
    card.className = 'order-card';
    const left = document.createElement('div');
    const heading = document.createElement('div'); heading.className = 'order-top';
    const title = document.createElement('h3'); title.textContent = `Order #${order.id}`;
    const status = document.createElement('span'); status.className = `status-pill ${String(order.status).toLowerCase()}`; status.textContent = order.status.replaceAll('_', ' ');
    heading.append(title, status);
    const meta = document.createElement('p'); meta.className = 'order-meta';
    meta.textContent = `${order.slot_date} · ${order.starts_at}–${order.ends_at} · Pickup code ${order.pickup_code} · Payment ${order.payment_status || 'PENDING'}`;
    const itemList = document.createElement('div'); itemList.className = 'order-items';
    itemList.textContent = (order.items || []).map((item) => `${item.quantity} × ${item.name}`).join(' · ');
    left.append(heading, meta, itemList);
    const right = document.createElement('div'); right.className = 'order-actions';
    const amount = document.createElement('span'); amount.className = 'order-total'; amount.textContent = money(order.total_cents); right.append(amount);
    const action = (label, callback) => {
      const button = document.createElement('button');
      button.type = 'button'; button.className = 'order-action'; button.textContent = label;
      button.addEventListener('click', callback); right.append(button);
    };
    if (!kitchen && order.payment_status === 'PENDING') {
      action('Verify / Re-sync payment', async () => {
        try {
          const result = await CampusBiteApi.verifyPayment(order.reference);
          if (result.payment.status === 'PENDING') {
            state.pendingPayment = { ...order, payment: { reference: order.reference } };
            $('#payment-summary').textContent = `Order #${order.id} · ${money(order.total_cents)} · Reference ${order.reference}`;
            $('#payment-dialog').showModal();
          } else {
            notify(`Payment is ${result.payment.status.toLowerCase()}.`);
          }
          await Promise.all([loadOrders(), loadMenu(), loadSlots()]);
        } catch (error) { notify(error.message, true); }
      });
    }
    if (kitchen) {
      const next = { CONFIRMED: ['Start preparing', 'PREPARING'], PREPARING: ['Mark ready · send SMS', 'READY'], READY: ['Mark picked up', 'PICKED_UP'] }[order.status];
      if (next) action(next[0], async () => {
        try {
          await CampusBiteApi.updateStatus(order.id, next[1]);
          notify(next[1] === 'READY' ? `Order #${order.id} marked ready. Pickup SMS sent once.` : `Order #${order.id} updated.`);
          await Promise.all([loadOrders(), loadAudit()]);
        } catch (error) { notify(error.message, true); }
      });
    }
    card.append(left, right);
    return card;
  }

  function renderOrders() {
    const list = $('#orders-list'); list.replaceChildren();
    if (!state.orders.length) return showEmpty(list, 'No orders yet. Your next great lunch starts in the menu.');
    state.orders.forEach((order) => list.append(orderCard(order)));
  }

  function renderKitchen() {
    const list = $('#kitchen-list'); list.replaceChildren();
    const orders = state.orders.filter((order) => ['CONFIRMED', 'PREPARING', 'READY'].includes(order.status));
    if (!orders.length) return showEmpty(list, 'The kitchen queue is clear. Paid orders appear here.');
    orders.forEach((order) => list.append(orderCard(order, true)));
  }

  function showEmpty(container, message) {
    const empty = document.createElement('div'); empty.className = 'empty-panel'; empty.textContent = message; container.append(empty);
  }

  function renderStock() {
    const container = $('#stock-audit'); container.replaceChildren();
    state.menu.forEach((item) => {
      const row = document.createElement('div'); row.className = 'audit-row';
      const name = document.createElement('strong'); name.textContent = item.name;
      const vendor = document.createElement('span'); vendor.textContent = item.vendor;
      const stock = document.createElement('code'); stock.textContent = `${item.stock} in stock`;
      row.append(name, vendor, stock); container.append(row);
    });
  }

  function renderPayments() {
    const container = $('#payment-audit'); container.replaceChildren();
    const orders = state.orders.filter((order) => order.reference);
    if (!orders.length) return showAuditEmpty(container, 'No sandbox payments yet.');
    orders.forEach((order) => {
      const row = document.createElement('div'); row.className = 'audit-row';
      const ref = document.createElement('code'); ref.textContent = order.reference;
      const channel = document.createElement('span'); channel.textContent = `${order.channel} · ${money(order.total_cents)}`;
      const status = document.createElement('strong'); status.textContent = order.payment_status;
      row.append(ref, channel, status); container.append(row);
    });
  }

  function showAuditEmpty(container, message) {
    const empty = document.createElement('div'); empty.className = 'audit-empty'; empty.textContent = message; container.append(empty);
  }

  async function loadAudit() {
    const [sms] = await Promise.all([CampusBiteApi.smsOutbox()]);
    const container = $('#sms-audit'); container.replaceChildren();
    if (!sms.messages.length) showAuditEmpty(container, 'No pickup alerts sent yet.');
    sms.messages.forEach((message) => {
      const row = document.createElement('div'); row.className = 'audit-row';
      const order = document.createElement('strong'); order.textContent = `Order #${message.order_id} · ${message.pickup_code}`;
      const phone = document.createElement('span'); phone.textContent = message.phone;
      const status = document.createElement('code'); status.textContent = message.status;
      row.append(order, phone, status); container.append(row);
    });
  }

  async function refreshAll() {
    try { await Promise.all([loadMenu(), loadSlots(), loadOrders(), loadAudit()]); }
    catch (error) { notify(error.message, true); }
  }

  document.querySelectorAll('.tab').forEach((tab) => tab.addEventListener('click', () => {
    document.querySelectorAll('.tab').forEach((entry) => entry.classList.toggle('active', entry === tab));
    document.querySelectorAll('.view').forEach((view) => view.classList.toggle('active', view.id === `view-${tab.dataset.view}`));
    if (tab.dataset.view === 'kitchen' || tab.dataset.view === 'orders') loadOrders().catch((error) => notify(error.message, true));
    if (tab.dataset.view === 'audit') Promise.all([loadAudit(), loadMenu(), loadOrders()]).catch((error) => notify(error.message, true));
  }));
  $('#checkout-button').addEventListener('click', checkout);
  $('#refresh-menu').addEventListener('click', () => Promise.all([loadMenu(), loadSlots()]).catch((error) => notify(error.message, true)));
  document.querySelectorAll('.refresh-orders').forEach((button) => button.addEventListener('click', () => loadOrders().catch((error) => notify(error.message, true))));
  $('#simulate-success').addEventListener('click', () => settlePayment('success'));
  $('#simulate-failure').addEventListener('click', () => settlePayment('failed'));
  $('#simulate-webhook').addEventListener('click', () => settlePayment('success', true));
  $('#reset-demo').addEventListener('click', async () => {
    if (!window.confirm('Reset all orders, payments, stock, and SMS messages to the seeded demo dataset?')) return;
    try {
      await CampusBiteApi.reset();
      state.cart.clear(); state.pendingPayment = null;
      await refreshAll();
      notify('Demo data reset. Inventory and the full 12:15 slot are restored.');
    } catch (error) { notify(error.message, true); }
  });
  refreshAll();
})();
