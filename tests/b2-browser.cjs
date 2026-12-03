const { spawn } = require('node:child_process');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');

function freePort() {
  return new Promise((resolve, reject) => {
    const srv = net.createServer();
    srv.listen(0, '127.0.0.1', () => {
      const p = srv.address().port;
      srv.close(() => resolve(p));
    });
    srv.on('error', reject);
  });
}

function sleep(ms) {
  return new Promise((r) => setTimeout(r, ms));
}

class CdpPage {
  constructor(ws) {
    this.ws = ws;
    this.seq = 0;
    this.pending = new Map();
    this.errors = [];
    this.failedRequests = [];
    ws.addEventListener('message', (ev) => {
      const msg = JSON.parse(String(ev.data));
      if (msg.id && this.pending.has(msg.id)) {
        const { resolve, reject } = this.pending.get(msg.id);
        this.pending.delete(msg.id);
        if (msg.error) reject(new Error(msg.error.message || JSON.stringify(msg.error)));
        else resolve(msg.result);
      } else if (msg.method === 'Runtime.exceptionThrown') {
        const desc = msg.params?.exceptionDetails?.exception?.description
          || msg.params?.exceptionDetails?.text || 'Unknown JS exception';
        this.errors.push(desc);
      } else if (msg.method === 'Network.responseReceived') {
        const st = msg.params?.response?.status || 0;
        const url = msg.params?.response?.url || '';
        if (st >= 500) this.failedRequests.push(`${st} ${url}`);
      } else if (msg.method === 'Page.javascriptDialogOpening') {
        this.send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
      }
    });
  }

  send(method, params = {}) {
    const id = ++this.seq;
    return new Promise((resolve, reject) => {
      this.pending.set(id, { resolve, reject });
      this.ws.send(JSON.stringify({ id, method, params }));
    });
  }

  async init() {
    await this.send('Page.enable');
    await this.send('Runtime.enable');
    await this.send('Network.enable');
    await this.send('DOM.enable');
  }

  async setViewport(width, height = 900) {
    await this.send('Emulation.setDeviceMetricsOverride', {
      width, height, deviceScaleFactor: 1, mobile: width <= 600,
    });
    await sleep(160);
  }

  async goto(url) {
    await this.send('Page.navigate', { url });
    await this.waitFor(() => document.readyState === 'complete', 12000);
    await sleep(250);
  }

  async reload() {
    await this.send('Page.reload', { ignoreCache: false });
    await this.waitFor(() => document.readyState === 'complete', 12000);
    await sleep(300);
  }

  async eval(fnOrExpr, ...args) {
    const expression = typeof fnOrExpr === 'function'
      ? `(${fnOrExpr.toString()})(${args.map((a) => JSON.stringify(a)).join(',')})`
      : fnOrExpr;
    const res = await this.send('Runtime.evaluate', {
      expression,
      awaitPromise: true,
      returnByValue: true,
    });
    if (res.exceptionDetails) {
      throw new Error(res.exceptionDetails.exception?.description || res.exceptionDetails.text || 'Eval failed');
    }
    return res.result ? res.result.value : undefined;
  }

  async waitFor(fn, timeoutMs = 8000, ...args) {
    const deadline = Date.now() + timeoutMs;
    while (Date.now() < deadline) {
      try {
        const ok = await this.eval(fn, ...args);
        if (ok) return ok;
      } catch (_) {}
      await sleep(100);
    }
    throw new Error('Timed out waiting for condition: ' + fn.toString());
  }

  async waitForSelector(sel, timeoutMs = 8000) {
    return this.waitFor((s) => Boolean(document.querySelector(s)), timeoutMs, sel);
  }

  async click(sel) {
    await this.waitForSelector(sel);
    const ok = await this.eval((s) => {
      const el = document.querySelector(s);
      if (!el) return false;
      el.scrollIntoView({ block: 'center', inline: 'center' });
      el.click();
      return true;
    }, sel);
    assert(ok, 'Failed to click ' + sel);
    await sleep(140);
  }

  async fill(sel, value) {
    await this.waitForSelector(sel);
    await this.eval((s, v) => {
      const el = document.querySelector(s);
      el.focus();
      el.value = v;
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    }, sel, String(value));
    await sleep(60);
  }

  async selectOption(sel, value) {
    await this.waitForSelector(sel);
    await this.eval((s, v) => {
      const el = document.querySelector(s);
      el.value = v;
      el.dispatchEvent(new Event('change', { bubbles: true }));
    }, sel, String(value));
    await sleep(80);
  }

  async screenshot(filePath) {
    const res = await this.send('Page.captureScreenshot', { format: 'png' });
    fs.writeFileSync(filePath, Buffer.from(res.data, 'base64'));
  }
}

(async () => {
  const base = process.env.B2_BASE;
  const adminPassword = process.env.B2_ADMIN_PASSWORD;
  assert(base, 'B2_BASE is required');
  fs.mkdirSync('tests/artifacts', { recursive: true });

  const chromePath = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
  assert(fs.existsSync(chromePath), 'Chrome not found at ' + chromePath);

  const debugPort = await freePort();
  const profileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'tb-b2-chrome-'));
  const chrome = spawn(chromePath, [
    '--headless=new',
    '--disable-gpu',
    '--no-first-run',
    '--no-default-browser-check',
    `--remote-debugging-port=${debugPort}`,
    `--user-data-dir=${profileDir}`,
    'about:blank',
  ], { stdio: 'ignore', windowsHide: true });

  let ws;
  try {
    let target = null;
    for (let i = 0; i < 60; i++) {
      try {
        const list = await (await fetch(`http://127.0.0.1:${debugPort}/json/list`)).json();
        target = list.find((t) => t.type === 'page' && t.webSocketDebuggerUrl);
        if (target) break;
      } catch (_) {}
      await sleep(150);
    }
    assert(target, 'Chrome DevTools endpoint did not start');

    ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
      ws.addEventListener('open', resolve, { once: true });
      ws.addEventListener('error', reject, { once: true });
    });

    const page = new CdpPage(ws);
    await page.init();
    await page.setViewport(1366, 900);

    const options = await (await fetch(base + '/api/orders/options.php')).json();
    const tea = options.drink_options.find((d) => d.is_default);
    const milk = options.drink_options.find((d) => !d.is_default);
    const schedule = options.pickup_schedule;

    // 1. Entering Menu as guest displays coastal Member Choice Modal; verify 3-size RWD & screenshots.
    await page.goto(base + '/index.html');
    await page.waitForSelector('#menu-grid article');
    await page.waitForSelector('#member-choice-dialog[open]');
    for (const width of [375, 1024, 1366]) {
      await page.setViewport(width, 900);
      const noOverflow = await page.eval(() => {
        const el = document.getElementById('member-choice-dialog');
        return el.scrollWidth <= el.clientWidth + 1;
      });
      assert(noOverflow, 'Choice modal horizontal overflow at ' + width);
      await page.screenshot(`tests/artifacts/b2-choice-${width}.png`);
    }
    console.log('PASS choice modal appears on menu entry and passes 3-size RWD');

    // 2. Continue as Guest dismisses modal and does not reappear on reload in same session.
    await page.setViewport(1366, 900);
    await page.click('#choice-continue-guest');
    await sleep(200);
    assert.equal(await page.eval(() => document.getElementById('member-choice-dialog').open), false);
    await page.reload();
    await page.waitForSelector('#menu-grid article');
    await sleep(500);
    assert.equal(await page.eval(() => document.getElementById('member-choice-dialog').open), false);
    console.log('PASS Continue as Guest suppresses choice modal for same browser session');

    // 3. Guest can browse, choose meal+drink, and complete an order without signing in.
    if (schedule.accepting) {
      await page.click('#menu-grid article[data-id="1"]');
      await page.waitForSelector('#dish-dialog[open]');
      await page.selectOption('#dish-drink', String(tea.id));
      await page.click('#add-to-cart');
      await page.click('#open-cart');
      await page.waitForSelector('#cart-dialog[open]');
      await page.click('#start-checkout');
      await page.click('#checkout-next');
      await page.click('#checkout-next');
      await page.fill('#customer-name', 'Browser Guest');
      await page.fill('#customer-phone', '0911-000-111');
      await page.selectOption('#pickup-location', options.pickup_locations[0]);
      await page.selectOption('#pickup-time', schedule.date + ' ' + schedule.slots[0]);
      await page.click('#review-order');
      await page.waitForSelector('#review-dialog[open]');
      await page.click('#place-order');
      await page.waitForSelector('#complete-dialog[open]');
      assert.equal(await page.eval(() => document.getElementById('complete-member-orders').hidden), true);
      await page.click('[data-close-dialog="complete-dialog"]');
      console.log('PASS browser guest completes order without login');
    }

    // 4. Open Register & Login modals via top-right Member Entry pill; verify 3-size RWD & screenshots.
    await page.click('#member-entry');
    await page.waitForSelector('#member-choice-dialog[open]');
    await page.click('#choice-member-register');
    await page.waitForSelector('#member-auth-dialog[open]');
    for (const width of [375, 1024, 1366]) {
      await page.setViewport(width, 900);
      const noOverflow = await page.eval(() => {
        const el = document.getElementById('member-auth-dialog');
        return el.scrollWidth <= el.clientWidth + 1;
      });
      assert(noOverflow, 'Register modal horizontal overflow at ' + width);
      await page.screenshot(`tests/artifacts/b2-register-${width}.png`);
    }
    await page.click('[data-auth-tab="login"]');
    await page.setViewport(1366, 900);
    await page.screenshot('tests/artifacts/b2-login-1366.png');
    await page.setViewport(375, 900);
    await page.screenshot('tests/artifacts/b2-login-375.png');
    console.log('PASS login & register modals pass 3-size RWD');

    // 5. Register a real member account via UI -> lands in Member Center.
    await page.setViewport(1366, 900);
    await page.click('[data-auth-tab="register"]');
    await page.fill('#member-reg-name', 'Coral Lin');
    await page.fill('#member-reg-email', 'coral.lin@gmail.com');
    await page.fill('#member-reg-phone', '0922-333-444');
    await page.fill('#member-reg-password', 'WavePass2026!');
    await page.fill('#member-reg-confirm', 'WavePass2026!');
    await page.click('#member-register-submit');

    await page.waitForSelector('#member-center-dialog[open]');
    await page.waitFor(() => document.getElementById('member-profile-name').textContent.includes('Coral Lin'));
    const profileText = await page.eval(() => document.getElementById('member-tab-profile').innerText);
    assert.match(profileText, /Coral Lin/);
    assert.match(profileText, /coral\.lin@gmail\.com/);
    assert.match(profileText, /0922-333-444/);
    assert.match(profileText, /Reward Points/);
    assert.match(profileText, /My Rewards/);
    assert.match(profileText, /Point History/);
    assert.match(profileText, /Coming Soon/);

    for (const width of [375, 1024, 1366]) {
      await page.setViewport(width, 900);
      const noOverflow = await page.eval(() => {
        const el = document.getElementById('member-center-dialog');
        return el.scrollWidth <= el.clientWidth + 1;
      });
      assert(noOverflow, 'Member Center profile overflow at ' + width);
      await page.screenshot(`tests/artifacts/b2-center-profile-${width}.png`);
    }
    await page.click('[data-close-member-dialog="member-center-dialog"]');
    console.log('PASS registration opens Member Center with profile & reserved rewards');

    // 6. Logged-in member reloads page (even with fresh sessionStorage) -> Choice Modal NEVER shown.
    await page.setViewport(1366, 900);
    await page.eval(() => sessionStorage.clear());
    await page.reload();
    await page.waitForSelector('#menu-grid article');
    await page.waitFor(() => document.getElementById('member-entry').innerText.includes('Coral Lin'));
    await sleep(400);
    assert.equal(await page.eval(() => document.getElementById('member-choice-dialog').open), false);
    console.log('PASS logged-in member never sees choice modal even on fresh sessionStorage');

    // 7. Member places an order: verify autofill, edit contact info for this order, verify profile unchanged & order details!
    if (schedule.accepting) {
      await page.click('#menu-grid article[data-id="1"]');
      await page.waitForSelector('#dish-dialog[open]');
      await page.selectOption('#dish-drink', String(milk.id));
      await page.click('#add-to-cart');
      await page.click('#open-cart');
      await page.waitForSelector('#cart-dialog[open]');
      await page.click('#utensil-controls button[aria-label="Increase Spoon"]');
      await page.click('#start-checkout');
      await page.click('#checkout-next');
      await page.click('#checkout-next');
      await sleep(200);
      assert.equal(await page.eval(() => document.getElementById('customer-name').value), 'Coral Lin');
      assert.equal(await page.eval(() => document.getElementById('customer-phone').value), '0922-333-444');
      await page.screenshot('tests/artifacts/b2-checkout-member-1366.png');

      await page.fill('#customer-name', 'Coral Friend Pickup');
      await page.fill('#customer-phone', '0988-111-222');
      await page.selectOption('#pickup-location', options.pickup_locations[1]);
      await page.selectOption('#pickup-time', schedule.date + ' ' + schedule.slots[0]);
      await page.fill('#cart-note', 'Less ice please');
      await page.click('#review-order');
      await page.waitForSelector('#review-dialog[open]');
      await page.click('#place-order');
      await page.waitForSelector('#complete-dialog[open]');
      assert.equal(await page.eval(() => document.getElementById('complete-member-orders').hidden), false);
      await page.click('#complete-member-orders');

      await page.waitForSelector('#member-center-dialog[open]');
      await page.waitForSelector('.tb-order-card');
      assert.match(await page.eval(() => document.getElementById('member-center-greeting').innerText), /Coral Lin/);
      assert.match(await page.eval(() => document.getElementById('member-orders-list').innerText), /Coral Friend Pickup/);
      for (const width of [375, 1024, 1366]) {
        await page.setViewport(width, 900);
        const noOverflow = await page.eval(() => {
          const el = document.getElementById('member-center-dialog');
          return el.scrollWidth <= el.clientWidth + 1;
        });
        assert(noOverflow, 'Member Center orders list overflow at ' + width);
        await page.screenshot(`tests/artifacts/b2-center-orders-${width}.png`);
      }

      await page.click('.tb-order-view-btn');
      await page.waitForSelector('.tb-order-detail-card');
      const detailText = await page.eval(() => document.getElementById('member-order-detail-content').innerText);
      assert.match(detailText, /Fresh Milk Tea/);
      assert.match(detailText, /Spoon/);
      assert.match(detailText, /Coral Friend Pickup/);
      assert.match(detailText, /Less ice please/);
      for (const width of [375, 1024, 1366]) {
        await page.setViewport(width, 900);
        const noOverflow = await page.eval(() => {
          const el = document.getElementById('member-center-dialog');
          return el.scrollWidth <= el.clientWidth + 1;
        });
        assert(noOverflow, 'Member Center order detail overflow at ' + width);
        await page.screenshot(`tests/artifacts/b2-center-detail-${width}.png`);
      }

      await page.click('[data-center-tab="profile"]');
      await sleep(300);
      assert.equal(await page.eval(() => document.getElementById('member-profile-name').innerText), 'Coral Lin');
      assert.equal(await page.eval(() => document.getElementById('member-profile-phone').innerText), '0922-333-444');
      console.log('PASS member checkout autofill, per-order override without overwriting profile, and order history/detail');
    }

    // 8. Logout from Member Center
    await page.setViewport(1366, 900);
    await page.click('#member-logout-btn');
    await page.waitFor(() => !document.getElementById('member-center-dialog').open);
    await page.waitFor(() => document.getElementById('member-entry').innerText.includes('Member Login'));
    console.log('PASS member logout resets UI to guest state');

    // 9. Admin Control Deck distinguishes Member Order vs Guest Order
    await page.goto(base + '/admin/login.php');
    await page.fill('[name="username"]', 'qa_admin');
    await page.fill('[name="password"]', adminPassword);
    await page.click('button[type="submit"]');
    await page.waitFor(() => location.pathname.endsWith('/admin/foods/index.php'));
    await page.goto(base + '/admin/orders/index.php');
    const adminListText = await page.eval(() => document.body.innerText);
    assert.match(adminListText, /Member Order/);
    assert.match(adminListText, /Guest Order/);
    await page.screenshot('tests/artifacts/b2-admin-orders-1366.png');
    await page.click('.order-card a.button');
    await page.waitFor(() => location.pathname.endsWith('/admin/orders/detail.php'));
    assert.match(await page.eval(() => document.body.innerText), /Order Type/);
    await page.screenshot('tests/artifacts/b2-admin-detail-1366.png');
    console.log('PASS admin orders list & detail distinguish Member Order vs Guest Order');

    // 10. Main page top-right floating entry pill at 375px / 1024px / 1366px
    await page.goto(base + '/index.html');
    await page.waitForSelector('#menu-grid article');
    for (const width of [375, 1024, 1366]) {
      await page.setViewport(width, 900);
      const noOverflow = await page.eval(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1);
      assert(noOverflow, 'Main page horizontal overflow at ' + width);
      await page.screenshot(`tests/artifacts/b2-menu-pill-${width}.png`);
    }

    assert.deepEqual(page.errors, [], 'Unexpected JS errors: ' + page.errors.join('; '));
    assert.deepEqual(page.failedRequests, [], 'Unexpected 5xx responses: ' + page.failedRequests.join('; '));
    console.log('PASS all B-2 browser, 3-size RWD, and visual checks (0 JS errors, 0 5xx)');
  } finally {
    if (ws) try { ws.close(); } catch (_) {}
    chrome.kill();
    try { fs.rmSync(profileDir, { recursive: true, force: true }); } catch (_) {}
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
