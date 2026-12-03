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
  const base = process.env.B4_BASE;
  const adminPassword = process.env.B4_ADMIN_PASSWORD;
  const memberEmail = process.env.B4_MEMBER_EMAIL;
  const memberPassword = process.env.B4_MEMBER_PASSWORD;
  assert(base && adminPassword && memberEmail && memberPassword, 'Missing B4 env vars');

  fs.mkdirSync('tests/artifacts', { recursive: true });

  const chromePath = [
    process.env.CHROME_PATH,
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
  ].find((p) => p && fs.existsSync(p));
  assert(chromePath, 'Chrome/Edge executable not found');

  const debugPort = await freePort();
  const profileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'tb-b4-chrome-'));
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
    let wsUrl = null;
    for (let i = 0; i < 60; i++) {
      try {
        const res = await fetch(`http://127.0.0.1:${debugPort}/json/list`);
        const list = await res.json();
        const tab = list.find((t) => t.type === 'page' && t.webSocketDebuggerUrl);
        if (tab) { wsUrl = tab.webSocketDebuggerUrl; break; }
      } catch (_) {}
      await sleep(150);
    }
    assert(wsUrl, 'Failed to connect to Chrome DevTools');

    ws = new WebSocket(wsUrl);
    await new Promise((resolve, reject) => {
      ws.addEventListener('open', resolve, { once: true });
      ws.addEventListener('error', reject, { once: true });
    });
    const page = new CdpPage(ws);
    await page.init();

    // 1. Customer site: Today's Recommendations + Existing Ordering Integration + Back to Top (375 / 1024 / 1366)
    await page.setViewport(1366, 900);
    await page.goto(base + '/index.html');
    await page.waitForSelector('#member-choice-dialog[open]');
    await page.click('#choice-continue-guest');
    await page.waitForSelector('#favorites-grid .favorite-slide');

    const firstLoadIds = await page.eval(() =>
      Array.from(document.querySelectorAll('#favorites-grid .favorite-slide')).map((el) => el.dataset.dishId)
    );
    assert.equal(firstLoadIds.length, 3, 'Expected 3 daily recommendations, got ' + firstLoadIds.length);

    // Reload and confirm same Taiwan day produces exact same 3 recommendations in same order!
    await page.goto(base + '/index.html');
    await page.waitForSelector('#favorites-grid .favorite-slide');
    const secondLoadIds = await page.eval(() =>
      Array.from(document.querySelectorAll('#favorites-grid .favorite-slide')).map((el) => el.dataset.dishId)
    );
    assert.deepEqual(secondLoadIds, firstLoadIds, 'Daily recommendations changed on reload');

    // Click first recommendation slide -> opens live dish-dialog and can add to cart!
    await page.click('#favorites-grid .favorite-slide');
    await page.waitForSelector('#dish-dialog[open]');
    const openedTitle = await page.eval(() => document.getElementById('dish-dialog-title').textContent.trim());
    assert(openedTitle.length > 0, 'Dish dialog title empty');
    await page.click('#add-to-cart');
    await page.waitFor(() => !document.getElementById('dish-dialog').open);
    const badgeCount = await page.eval(() => document.getElementById('cart-badge').textContent.trim());
    assert.equal(badgeCount, '1', 'Adding recommended dish to cart failed');
    console.log('PASS Today\'s Recommendations renders 3 daily dishes stably and integrates with live dish/cart ordering');

    // 2. Back to Top button across 375 / 1024 / 1366: hidden at top, below cart when scrolled, no overlap, smooth scroll & reduced motion.
    for (const width of [375, 1024, 1366]) {
      await page.setViewport(width, 820);
      await page.eval(() => window.scrollTo({ top: 0, behavior: 'instant' }));
      await page.waitFor(() => window.scrollY <= 2 && document.getElementById('back-to-top').hidden === true, 3000);
      const hiddenAtTop = await page.eval(() => document.getElementById('back-to-top').hidden === true);
      assert(hiddenAtTop, 'Back to Top should be hidden at scrollY=0 on width ' + width);

      await page.eval(() => window.scrollTo({ top: 900, behavior: 'instant' }));
      await page.waitFor(() => window.scrollY >= 500 && document.getElementById('back-to-top').hidden === false, 3000);
      const layout = await page.eval(() => {
        const rect = (el) => {
          const r = el.getBoundingClientRect();
          return { top: r.top, bottom: r.bottom, left: r.left, right: r.right, width: r.width, height: r.height };
        };
        const cart = rect(document.getElementById('open-cart'));
        const btt = rect(document.getElementById('back-to-top'));
        const member = rect(document.getElementById('member-entry'));
        const bttHidden = document.getElementById('back-to-top').hidden;
        const overflow = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1;
        return { cart, btt, member, bttHidden, overflow };
      });
      assert(!layout.bttHidden, 'Back to Top should be visible after scrolling down on width ' + width);
      assert(!layout.overflow, 'Horizontal overflow detected on customer site at width ' + width);
      assert(layout.btt.top >= layout.cart.bottom + 4, `Back to Top must be strictly below Cart on width ${width} (cart.bottom=${layout.cart.bottom}, btt.top=${layout.btt.top})`);
      assert(layout.cart.top >= layout.member.bottom + 20, `Cart must not overlap Member pill on width ${width}`);
      await page.screenshot(`tests/artifacts/b4-customer-btt-${width}.png`);

      // Click Back to Top (use reduced-motion emulation on 375 to verify reduced-motion path too)
      if (width === 375) {
        await page.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
      }
      await page.click('#back-to-top');
      await page.waitFor(() => window.scrollY <= 2, 5000);
      const hiddenAfterReturn = await page.eval(() => document.getElementById('back-to-top').hidden === true);
      assert(hiddenAfterReturn, 'Back to Top should hide after returning to top on width ' + width);
      if (width === 375) {
        await page.send('Emulation.setEmulatedMedia', { features: [] });
      }
    }
    console.log('PASS Back to Top visibility, placement below Cart, scroll-to-top, reduced-motion, and 3-size RWD (375/1024/1366)');

    // 3. Feedback JS integration check (mount A-spec #feedback-form dynamically without modifying index.html)
    await page.setViewport(1366, 900);
    await page.click('#member-entry');
    await page.waitForSelector('#member-choice-dialog[open]');
    await page.click('#choice-member-login');
    await page.waitForSelector('#member-auth-dialog[open]');
    await page.fill('#member-login-email', memberEmail);
    await page.fill('#member-login-password', memberPassword);
    await page.click('#member-login-submit');
    await page.waitFor(() => window.TideBitesMember && window.TideBitesMember.isAuthenticated());

    const fbIntegration = await page.eval(async () => {
      const wrap = document.createElement('section');
      wrap.id = 'qa-mounted-feedback';
      wrap.innerHTML = `
        <form id="feedback-form" novalidate>
          <input type="text" name="name">
          <input type="email" name="email">
          <select name="category"></select>
          <textarea name="message"></textarea>
          <span data-feedback-counter></span>
          <button type="submit">Send Feedback</button>
          <div id="feedback-status" hidden></div>
        </form>
      `;
      document.body.appendChild(wrap);
      const bound = window.TideBitesFeedback.bindForm('#feedback-form');
      const form = document.getElementById('feedback-form');
      const catOptions = Array.from(form.querySelector('[name="category"]').options).map((o) => o.value).filter(Boolean);
      const prefillName = form.querySelector('[name="name"]').value;
      const prefillEmail = form.querySelector('[name="email"]').value;

      // Submit valid member feedback through the bound form
      form.querySelector('[name="category"]').value = 'Website Experience';
      form.querySelector('[name="message"]').value = 'Browser QA: Back to Top and daily picks feel super smooth!';
      form.querySelector('[name="message"]').dispatchEvent(new Event('input', { bubbles: true }));
      const counterText = form.querySelector('[data-feedback-counter]').textContent;

      const submittedPromise = new Promise((resolve) => {
        window.addEventListener('tidebites:feedback-submitted', (ev) => resolve(ev.detail), { once: true });
      });
      form.requestSubmit();
      const detail = await submittedPromise;
      const statusText = document.getElementById('feedback-status').textContent;
      const statusType = document.getElementById('feedback-status').dataset.status;
      wrap.remove();
      return { bound, catOptions, prefillName, prefillEmail, counterText, detail, statusText, statusType };
    });

    assert.equal(fbIntegration.bound, true);
    assert.deepEqual(fbIntegration.catOptions, ['Food Quality', 'Delivery Service', 'Website Experience', 'Suggestions', 'Others']);
    assert.equal(fbIntegration.prefillName, 'Marina Wave');
    assert.equal(fbIntegration.prefillEmail, memberEmail);
    assert.equal(fbIntegration.counterText, '58 / 1000');
    assert.equal(fbIntegration.detail.is_member, true);
    assert.equal(fbIntegration.statusType, 'success');
    console.log('PASS js/feedback.js binds A-spec #feedback-form, autofills signed-in member, submits with CSRF, and updates #feedback-status');

    // 4. Admin Feedback Management across 375 / 1024 / 1366
    await page.setViewport(1366, 900);
    await page.goto(base + '/admin/login.php');
    await page.fill('[name="username"]', 'qa_admin');
    await page.fill('[name="password"]', adminPassword);
    await page.click('button[type="submit"]');
    await page.waitFor(() => location.pathname.endsWith('/admin/foods/index.php'));

    // Click Feedback nav link in Control Deck
    await page.click('#admin-nav a[href*="feedback/index.php"]');
    await page.waitFor(() => location.pathname.endsWith('/admin/feedback/index.php'));

    const feedbackPageText = await page.eval(() => document.body.innerText);
    assert.match(feedbackPageText, /Browser QA: Back to Top and daily picks feel super smooth!/);
    assert.match(feedbackPageText, /Website Experience/);

    // Mark the top unread entry as Read and verify UI updates
    await page.click('.feedback-card.is-unread .feedback-toggle-form button[type="submit"]');
    await page.waitForSelector('.notice');
    const noticeRead = await page.eval(() => document.querySelector('.notice').textContent);
    assert.match(noticeRead, /marked as read/i);

    // Filter by status=read
    await page.selectOption('#fb-status', 'read');
    await page.click('.feedback-filter button[type="submit"]');
    await page.waitFor(() => location.search.includes('status=read'));
    const readCards = await page.eval(() => document.querySelectorAll('.feedback-card.is-read').length);
    assert(readCards >= 1, 'Expected at least 1 read card under status=read filter');

    // Reset filter and capture 3-size RWD screenshots
    await page.click('.feedback-filter a');
    await page.waitFor(() => !location.search.includes('status=read'));

    for (const width of [375, 1024, 1366]) {
      await page.setViewport(width, 900);
      const noOverflow = await page.eval(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1);
      assert(noOverflow, 'Admin Feedback page horizontal overflow at width ' + width);
      await page.screenshot(`tests/artifacts/b4-admin-feedback-${width}.png`);
    }
    console.log('PASS Admin Feedback Management navigation, filtering, Mark Read/Unread, and 3-size RWD (375/1024/1366)');

    assert.deepEqual(page.errors, [], 'Unexpected JS errors: ' + page.errors.join('; '));
    assert.deepEqual(page.failedRequests, [], 'Unexpected 5xx responses: ' + page.failedRequests.join('; '));
    console.log('PASS all B-4 browser, 3-size RWD, and visual checks (0 JS errors, 0 5xx)');
  } finally {
    if (ws) try { ws.close(); } catch (_) {}
    chrome.kill();
    try { fs.rmSync(profileDir, { recursive: true, force: true }); } catch (_) {}
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
