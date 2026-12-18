(() => {
  const api = async (path, options = {}) => {
    const response = await fetch(`api/${path.replace(/^\//, '')}`, {
      ...options,
      headers: { 'Content-Type': 'application/json', ...(options.headers || {}) },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
      const error = new Error(payload.error || `Request failed (${response.status})`);
      error.code = payload.code;
      error.status = response.status;
      throw error;
    }
    return payload;
  };
  window.CampusBiteApi = {
    menu: () => api('menu'),
    slots: (date) => api(`slots${date ? `?date=${encodeURIComponent(date)}` : ''}`),
    orders: () => api('orders'),
    createOrder: (body) => api('orders', { method: 'POST', body: JSON.stringify(body) }),
    updateStatus: (id, status) => api(`orders/${id}/status`, { method: 'PATCH', body: JSON.stringify({ status }) }),
    verifyPayment: (reference, result) => api('payments/verify', { method: 'POST', body: JSON.stringify({ reference, ...(result ? { result } : {}) }) }),
    webhook: (reference, result) => api('payments/webhook', { method: 'POST', body: JSON.stringify({ reference, result }) }),
    smsOutbox: () => api('sms-outbox'),
    reset: () => api('demo/reset', { method: 'POST', body: '{}' }),
  };
})();
