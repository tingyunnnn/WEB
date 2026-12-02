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
    await sleep(150);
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
  const base = process.env.B3_BASE;
  const adminPassword = process.env.B3_ADMIN_PASSWORD;
  const memberEmail = process.env.B3_MEMBER_EMAIL;
  const memberPassword = process.env.B3_MEMBER_PASSWORD;
  assert(base && adminPassword && memberEmail && memberPassword, 'Missing B3 env vars');
  fs.mkdirSync('tests/artifacts', { recursive: true });

  const chromePath = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
  assert(fs.existsSync(chromePath), 'Chrome not found');

  const debugPort = await freePort();
  const profileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'tb-b3-chrome-'));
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
    const milk = options.drink_options.find((d) => !d.is_default);
    const schedule = options.pickup_schedule;

    // 1. Verify Midterm Special tag on menu card & dish detail modal.
    await page.goto(base + '/index.html');
    await page.waitForSelector('#menu-grid article[data-id="1"]');
    await page.waitForSelector('#member-choice-dialog[open]');
    await page.click('#choice-continue-guest');

    const card1Text = await page.eval(() => document.querySelector('#menu-grid article[data-id="1"]').innerText);
    assert.match(card1Text, /Midterm Special/);
    await page.screenshot('tests/artifacts/b3-menu-promo-1366.png');

    await page.click('#menu-grid article[data-id="1"]');
    await page.waitForSelector('#dish-dialog[open]');
    assert.match(await page.eval(() => document.getElementById('dish-dialog-promo').innerText), /Midterm Special/);
    await page.selectOption('#dish-drink', String(milk.id));
    await page.click('#add-to-cart');
    console.log('PASS promo tag displays on menu card and dish detail');

    // 2. Open Cart as Guest -> verify guest perk hint & standard pricing -> Step 2 sign-in live update!
    await page.click('#open-cart');
    await page.waitForSelector('#cart-dialog[open]');
    await page.click('#utensil-controls button[aria-label="Increase Chopsticks"]');
    await page.click('#utensil-controls button[aria-label="Increase Chopsticks"]');
    await page.click('#start-checkout');
    await page.click('#checkout-next');
    await sleep(150);

    // Guest Step 2: 129 + 20 = 149 eligible + 10 utensils = 159 total, guest hint visible.
    assert.equal(await page.eval(() => document.getElementById('checkout-guest-perk-hint').hidden), false);
    assert.equal(await page.eval(() => document.getElementById('checkout-rewards-box').hidden), true);
    assert.equal(await page.eval(() => document.getElementById('cart-total').textContent), 'NT$159');

    // Sign in directly from Step 2 guest hint -> live recalculation!
    await page.click('#checkout-guest-perk-hint button');
    await page.waitForSelector('#member-auth-dialog[open]');
    await page.fill('#member-login-email', memberEmail);
    await page.fill('#member-login-password', memberPassword);
    await page.click('#member-login-submit');
    await page.waitFor(() => !document.getElementById('member-auth-dialog').open);
    await page.waitFor(() => !document.getElementById('checkout-rewards-box').hidden);

    // Member (has 12 pts!) Step 2 default (redeem unchecked):
    // eligible 149 -> 10% = 15 -> 134 (+10 utensils = 144), earn +1 pt.
    assert.equal(await page.eval(() => document.getElementById('redeem-points-toggle').checked), false);
    assert.equal(await page.eval(() => document.getElementById('cart-member-discount').textContent), '−NT$15');
    assert.equal(await page.eval(() => document.getElementById('cart-total').textContent), 'NT$144');
    assert.equal(await page.eval(() => document.getElementById('cart-points-earn').textContent), '+1 pt');

    // Toggle redeem points ON (10 pts = -NT$30):
    // 134 - 30 = 104 (+10 utensils = 114), earn +1 pt.
    await page.click('#redeem-points-toggle');
    await sleep(120);
    assert.equal(await page.eval(() => document.getElementById('cart-points-discount').textContent), '−NT$30');
    assert.equal(await page.eval(() => document.getElementById('cart-total').textContent), 'NT$114');
    assert.equal(await page.eval(() => document.getElementById('cart-points-earn').textContent), '+1 pt');

    for (const width of [375, 1024, 1366]) {
      await page.setViewport(width, 900);
      const noOverflow = await page.eval(() => {
        const el = document.getElementById('cart-dialog');
        return el.scrollWidth <= el.clientWidth + 1;
      });
      assert(noOverflow, 'Checkout Step 2 overflow at ' + width);
      await page.screenshot(`tests/artifacts/b3-checkout-step2-${width}.png`);
    }
    console.log('PASS live login recalculation, opt-in points redemption, and Checkout Step 2 3-size RWD');

    // 3. Complete member order with combined discount + redemption.
    await page.setViewport(1366, 900);
    if (schedule.accepting) {
      await page.click('#checkout-next');
      await page.selectOption('#pickup-location', options.pickup_locations[0]);
      await page.selectOption('#pickup-time', schedule.date + ' ' + schedule.slots[0]);
      await page.click('#review-order');
      await page.waitForSelector('#review-dialog[open]');
      const reviewText = await page.eval(() => document.getElementById('review-details').innerText);
      assert.match(reviewText, /Member Discount \(10%\): −NT\$15/);
      assert.match(reviewText, /Points Redeemed \(10 pts\): −NT\$30/);
      assert.match(reviewText, /Total: NT\$114/);
      await page.click('#place-order');
      await page.waitForSelector('#complete-dialog[open]');
      const completeText = await page.eval(() => document.getElementById('complete-details').innerText);
      assert.match(completeText, /Member Discount \(10%\): −NT\$15/);
      assert.match(completeText, /Points Redeemed \(10 pts\): −NT\$30/);
      assert.match(completeText, /Total: NT\$114/);
      assert.match(completeText, /Reward Points Earned: \+1 pt/);
      await page.click('#complete-member-orders');
      console.log('PASS browser member order with 10% + 10-pt redemption completed and verified');
    } else {
      await page.click('[data-close-dialog="cart-dialog"]');
      await page.click('#member-entry');
    }

    // 4. Inspect Member Center across 375 / 1024 / 1366: Profile & Rewards (Stamp Card), Point History, Order Detail!
    await page.waitForSelector('#member-center-dialog[open]');
    await page.click('[data-center-tab="profile"]');
    await page.waitFor(() => document.querySelectorAll('#member-points-stamps .tb-point-bubble').length === 10);
    for (const width of [375, 1024, 1366]) {
      await page.setViewport(width, 900);
      const noOverflow = await page.eval(() => {
        const el = document.getElementById('member-center-dialog');
        return el.scrollWidth <= el.clientWidth + 1;
      });
      assert(noOverflow, 'Member Center Profile & Rewards overflow at ' + width);
      await page.screenshot(`tests/artifacts/b3-center-rewards-${width}.png`);
    }

    await page.click('[data-center-tab="points"]');
    await page.waitForSelector('.tb-point-row');
    const histText = await page.eval(() => document.getElementById('member-points-history-list').innerText);
    assert.match(histText, /-10 pts/);
    assert.match(histText, /\+1 pt/);
    for (const width of [375, 1024, 1366]) {
      await page.setViewport(width, 900);
      const noOverflow = await page.eval(() => {
        const el = document.getElementById('member-center-dialog');
        return el.scrollWidth <= el.clientWidth + 1;
      });
      assert(noOverflow, 'Member Center Point History overflow at ' + width);
      await page.screenshot(`tests/artifacts/b3-center-points-${width}.png`);
    }

    await page.click('[data-center-tab="orders"]');
    await page.waitForSelector('#member-orders-list .tb-order-view-btn');
    await page.click('#member-orders-list .tb-order-view-btn');
    await page.waitForSelector('.tb-order-detail-card');
    const detText = await page.eval(() => document.getElementById('member-order-detail-content').innerText);
    assert.match(detText, /Member Discount \(10%\)/);
    assert.match(detText, /Points Redeemed \(10 pts\)/);
    assert.match(detText, /Reward Points Earned/);
    await page.setViewport(1366, 900);
    await page.screenshot('tests/artifacts/b3-center-order-detail-1366.png');
    await page.setViewport(375, 900);
    await page.screenshot('tests/artifacts/b3-center-order-detail-375.png');
    console.log('PASS Member Center rewards stamp card, point history, and order detail 3-size RWD');

    // 5. Admin Control Deck: Food Management promo tag + Orders list/detail with Member 10% + Points & Legacy discount
    await page.setViewport(1366, 900);
    await page.goto(base + '/admin/login.php');
    await page.fill('[name="username"]', 'qa_admin');
    await page.fill('[name="password"]', adminPassword);
    await page.click('button[type="submit"]');
    await page.waitFor(() => location.pathname.endsWith('/admin/foods/index.php'));
    assert.match(await page.eval(() => document.body.innerText), /Midterm Special/);
    await page.screenshot('tests/artifacts/b3-admin-foods-1366.png');

    await page.goto(base + '/admin/orders/index.php');
    const adminOrdersText = await page.eval(() => document.body.innerText);
    assert.match(adminOrdersText, /Member 10% \+ Points/);
    assert.match(adminOrdersText, /Historical student discount/);
    await page.screenshot('tests/artifacts/b3-admin-orders-1366.png');

    await page.click('.order-card a.button');
    await page.waitFor(() => location.pathname.endsWith('/admin/orders/detail.php'));
    const adminDetText = await page.eval(() => document.body.innerText);
    assert.match(adminDetText, /Member Discount \(10%\)/);
    assert.match(adminDetText, /Points Redeemed/);
    assert.match(adminDetText, /Reward Points Earned/);
    await page.screenshot('tests/artifacts/b3-admin-order-detail-1366.png');
    console.log('PASS Admin Control Deck promo tags, member discounts, points, and legacy distinction');

    assert.deepEqual(page.errors, [], 'Unexpected JS errors: ' + page.errors.join('; '));
    assert.deepEqual(page.failedRequests, [], 'Unexpected 5xx responses: ' + page.failedRequests.join('; '));
    console.log('PASS all B-3 browser, 3-size RWD, and visual checks (0 JS errors, 0 5xx)');
  } finally {
    if (ws) try { ws.close(); } catch (_) {}
    chrome.kill();
    try { fs.rmSync(profileDir, { recursive: true, force: true }); } catch (_) {}
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
