(() => {
  'use strict';
  const root = document.querySelector('[data-panel-store-order]');

  function bindCopy(scope = document) {
    scope.querySelectorAll('[data-store-copy]').forEach((button) => {
      if (button.dataset.storeCopyBound === '1') return;
      button.dataset.storeCopyBound = '1';
      button.addEventListener('click', async () => {
        const value = button.getAttribute('data-store-copy') || '';
        try {
          await navigator.clipboard.writeText(value);
          const old = button.textContent;
          button.textContent = 'Copied';
          setTimeout(() => { button.textContent = old; }, 1200);
        } catch (_) {
          button.textContent = 'Copy failed';
        }
      });
    });
  }

  function bindUpiIntent(scope = document) {
    const intentRoot = scope.querySelector('[data-upi-intent]');
    if (!intentRoot || intentRoot.dataset.upiBound === '1') return;

    const upiUri = intentRoot.getAttribute('data-upi-uri') || '';
    if (!/^upi:\/\/pay\?/i.test(upiUri) || upiUri.length > 4096) return;

    intentRoot.dataset.upiBound = '1';
    const isAndroid = /Android/i.test(navigator.userAgent || '');
    const packages = {
      phonepe: 'com.phonepe.app',
      gpay: 'com.google.android.apps.nbu.paisa.user',
      bhim: 'in.org.npci.upiapp'
    };

    intentRoot.querySelectorAll('[data-upi-app]').forEach((button) => {
      button.addEventListener('click', () => {
        const app = (button.getAttribute('data-upi-app') || 'any').toLowerCase();

        // Generic UPI URI lets the OS choose an installed UPI-capable app.
        if (app === 'any' || !isAndroid || !packages[app]) {
          window.location.href = upiUri;
          return;
        }

        const queryIndex = upiUri.indexOf('?');
        if (queryIndex < 0) {
          window.location.href = upiUri;
          return;
        }

        const query = upiUri.slice(queryIndex + 1);
        const pkg = packages[app];
        const playStore = encodeURIComponent('https://play.google.com/store/apps/details?id=' + pkg);
        const intentUrl = `intent://pay?${query}#Intent;scheme=upi;package=${pkg};S.browser_fallback_url=${playStore};end`;
        window.location.href = intentUrl;
      });
    });
  }

  bindCopy();
  bindUpiIntent();
  if (!root) return;

  const token = root.getAttribute('data-token') || '';
  const label = root.querySelector('[data-store-status]');
  let stopped = false;
  let failures = 0;

  const esc = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

  async function poll() {
    if (stopped) return;
    try {
      const response = await fetch('/buy/status?token=' + encodeURIComponent(token), {
        method: 'GET',
        credentials: 'same-origin',
        headers: {'Accept': 'application/json'},
        cache: 'no-store'
      });
      const payload = await response.json();
      if (!response.ok || !payload.ok) throw new Error(payload.error || 'Payment check failed');

      failures = 0;
      const order = payload.order || {};
      if (order.status === 'fulfilled') {
        stopped = true;
        const ref = esc(order.referral_code);
        const endpoint = esc(order.endpoint_url);
        const expiry = esc(order.rental_expires_at);
        root.outerHTML = `
          <div class="store-success">
            <div class="store-success-mark">✓</div>
            <div><div class="eyebrow">PAYMENT VERIFIED</div><h2>Your Admin panel is ready</h2>
            <p class="muted">Save these details now. The referral is one-use and creates an Admin account with this dedicated API.</p></div>
            <div class="store-secret"><span>Admin referral</span><code>${ref}</code><button type="button" data-store-copy="${ref}">Copy</button></div>
            <div class="store-secret"><span>Dedicated API</span><code>${endpoint}</code><button type="button" data-store-copy="${endpoint}">Copy</button></div>
            <div class="store-expiry"><span>Rental valid until</span><strong>${expiry}</strong></div>
            <a class="primary wide" href="/register?ref=${encodeURIComponent(order.referral_code || '')}">Create Admin account</a>
          </div>`;
        bindCopy();
        return;
      }

      if (order.status === 'expired' || order.status === 'failed') {
        stopped = true;
        if (label) label.textContent = order.error || (order.status === 'expired' ? 'QR expired. Generate a new QR.' : 'Payment request failed.');
        return;
      }

      if (label) label.textContent = 'Waiting for captured payment…';
    } catch (error) {
      failures += 1;
      if (label) label.textContent = failures >= 3 ? 'Connection issue. Retrying payment check…' : 'Checking payment…';
    }

    if (!stopped) setTimeout(poll, 3000);
  }

  setTimeout(poll, 1200);
})();
