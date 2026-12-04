/* ===== TideBites Member System & Member Center =====
   Independent module exposing window.TideBitesMember and declarative
   [data-member-action] hooks for A's Header, Sidebar, and Membership Rewards. */
(function () {
  const SESSION_DISMISS_KEY = 'tidebites_member_entry_dismissed';

  const choiceDialog = document.getElementById('member-choice-dialog');
  const authDialog = document.getElementById('member-auth-dialog');
  const centerDialog = document.getElementById('member-center-dialog');
  const memberPill = document.getElementById('member-entry');

  if (!choiceDialog || !authDialog || !centerDialog) return;

  const state = {
    loaded: false,
    authenticated: false,
    member: null,
    csrfToken: '',
    ordersPage: 1,
    ordersPages: 1,
    ordersTotal: 0,
    ordersCache: null,
    activeCenterTab: 'profile',
    returnToCheckoutAfterAuth: false,
  };

  function money(n) {
    return 'NT$' + Number(n || 0).toLocaleString('en-US');
  }

  function initials(name) {
    const clean = String(name || '').trim();
    if (!clean) return 'M';
    const parts = clean.split(/\s+/);
    if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
    return clean.slice(0, 2).toUpperCase();
  }

  function showToast(message) {
    const toast = document.getElementById('cart-toast');
    if (!toast) return;
    toast.textContent = message;
    toast.hidden = false;
    clearTimeout(showToast.timer);
    showToast.timer = setTimeout(function () { toast.hidden = true; }, 2800);
  }

  function openDialog(dialog) {
    if (!dialog || dialog.open) return;
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
  }

  function closeDialog(dialog) {
    if (!dialog) return;
    if (typeof dialog.close === 'function' && dialog.open) dialog.close();
    else dialog.removeAttribute('open');
  }

  function anyOtherDialogOpen() {
    return Array.from(document.querySelectorAll('dialog')).some(function (d) {
      return d.open;
    });
  }

  function markChoiceDismissed() {
    try { sessionStorage.setItem(SESSION_DISMISS_KEY, '1'); } catch (e) { }
  }

  function isChoiceDismissed() {
    try { return sessionStorage.getItem(SESSION_DISMISS_KEY) === '1'; } catch (e) { return false; }
  }

  function emitMemberChange() {
    window.dispatchEvent(new CustomEvent('tidebites:member-changed', {
      detail: {
        authenticated: state.authenticated,
        member: state.member ? { ...state.member } : null,
      },
    }));
  }

  function syncSharedUI() {
    if (memberPill) {
      const avatar = memberPill.querySelector('.tb-member-pill-avatar');
      const label = memberPill.querySelector('.tb-member-pill-text');
      memberPill.classList.toggle('is-authenticated', state.authenticated);
      if (state.authenticated && state.member) {
        if (avatar) avatar.textContent = initials(state.member.name);
        if (label) label.textContent = state.member.name;
        memberPill.setAttribute('aria-label', 'Open Member Center for ' + state.member.name);
        memberPill.dataset.memberAction = 'center';
      } else {
        if (avatar) avatar.innerHTML = '<i class="fa fa-user" aria-hidden="true"></i>';
        if (label) label.textContent = 'Member Login';
        memberPill.setAttribute('aria-label', 'Member Login or Create Account');
        memberPill.dataset.memberAction = 'choice';
      }
      memberPill.hidden = false;
    }

    // Shared declarative hooks for A's Header, Sidebar, and Membership Rewards.
    document.querySelectorAll('[data-member-state-label]').forEach(function (el) {
      el.textContent = state.authenticated && state.member
        ? state.member.name
        : (el.dataset.memberGuestLabel || 'Member Login');
    });
    document.querySelectorAll('[data-member-guest-only]').forEach(function (el) {
      el.hidden = state.authenticated;
    });
    document.querySelectorAll('[data-member-auth-only]').forEach(function (el) {
      el.hidden = !state.authenticated;
    });

    const completeOrdersBtn = document.getElementById('complete-member-orders');
    if (completeOrdersBtn) completeOrdersBtn.hidden = !state.authenticated;

    emitMemberChange();
  }

  async function apiRequest(url, options) {
    const opts = options || {};
    const headers = Object.assign({ Accept: 'application/json' }, opts.headers || {});
    if (opts.body !== undefined) {
      headers['Content-Type'] = 'application/json';
    }
    if (opts.method && opts.method !== 'GET' && state.csrfToken) {
      headers['X-CSRF-Token'] = state.csrfToken;
    }
    const res = await fetch(url, {
      method: opts.method || 'GET',
      credentials: 'same-origin',
      headers: headers,
      body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
    });
    let data = null;
    try { data = await res.json(); } catch (e) { data = null; }
    if (data && typeof data.csrf_token === 'string' && data.csrf_token) {
      state.csrfToken = data.csrf_token;
    }
    return { ok: res.ok, status: res.status, data: data };
  }

  async function loadSession(options) {
    const opts = options || {};
    try {
      const res = await apiRequest('api/members/session.php');
      if (res.ok && res.data) {
        state.authenticated = Boolean(res.data.authenticated && res.data.member);
        state.member = state.authenticated ? res.data.member : null;
      } else {
        state.authenticated = false;
        state.member = null;
      }
    } catch (e) {
      state.authenticated = false;
      state.member = null;
    }
    state.loaded = true;
    syncSharedUI();

    if (opts.showEntryModalIfGuest && !state.authenticated && !isChoiceDismissed() && !anyOtherDialogOpen()) {
      openDialog(choiceDialog);
    }
    return getSessionSnapshot();
  }

  // ── Auth Dialog Tabs & Feedback ──
  const authAlert = document.getElementById('member-auth-alert');
  const loginForm = document.getElementById('member-login-form');
  const registerForm = document.getElementById('member-register-form');
  const authTitle = document.getElementById('member-auth-title');
  const authSubtitle = document.getElementById('member-auth-subtitle');

  function clearAuthFeedback() {
    if (authAlert) {
      authAlert.hidden = true;
      authAlert.textContent = '';
      authAlert.classList.remove('is-success');
    }
    authDialog.querySelectorAll('.tb-member-field-error').forEach(function (el) {
      el.textContent = '';
      el.hidden = true;
    });
    authDialog.querySelectorAll('input').forEach(function (input) {
      input.removeAttribute('aria-invalid');
    });
  }

  function showAuthAlert(message, isSuccess) {
    if (!authAlert) return;
    authAlert.textContent = message;
    authAlert.classList.toggle('is-success', Boolean(isSuccess));
    authAlert.hidden = false;
  }

  function showFieldErrors(form, fields) {
    if (!form || !fields || typeof fields !== 'object') return;
    let firstInvalid = null;
    Object.entries(fields).forEach(function ([name, msg]) {
      const input = form.querySelector('[name="' + name + '"]');
      const errEl = form.querySelector('[data-field-error="' + name + '"]');
      if (input) {
        input.setAttribute('aria-invalid', 'true');
        if (!firstInvalid) firstInvalid = input;
      }
      if (errEl) {
        errEl.textContent = msg;
        errEl.hidden = false;
      }
    });
    if (firstInvalid) firstInvalid.focus();
  }

  function setAuthMode(mode) {
    const isRegister = mode === 'register';
    clearAuthFeedback();
    authDialog.querySelectorAll('[data-auth-tab]').forEach(function (btn) {
      const active = btn.dataset.authTab === (isRegister ? 'register' : 'login');
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', String(active));
    });
    if (loginForm) loginForm.hidden = isRegister;
    if (registerForm) registerForm.hidden = !isRegister;
    if (authTitle) authTitle.textContent = isRegister ? 'Create a Free Account' : 'Welcome Back!';
    if (authSubtitle) {
      authSubtitle.textContent = isRegister
        ? 'Join TideBites for quick checkout autofill and easy access to your order history.'
        : 'Sign in with your email and password to open your Member Center.';
    }
  }

  function openAuth(mode, opts) {
    state.returnToCheckoutAfterAuth = Boolean(opts && opts.fromCheckout);
    closeDialog(choiceDialog);
    closeDialog(centerDialog);
    setAuthMode(mode);
    openDialog(authDialog);
    const targetInput = (mode === 'register' ? registerForm : loginForm)?.querySelector('input');
    if (targetInput) setTimeout(function () { targetInput.focus(); }, 30);
  }

  // Password visibility toggles
  authDialog.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const input = document.getElementById(btn.dataset.togglePassword);
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      const icon = btn.querySelector('i');
      if (icon) {
        icon.classList.toggle('fa-eye', !show);
        icon.classList.toggle('fa-eye-slash', show);
      }
    });
  });

  // Switch between Login and Register tabs
  authDialog.querySelectorAll('[data-auth-tab], [data-switch-auth]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      setAuthMode(btn.dataset.authTab || btn.dataset.switchAuth);
    });
  });

  async function handleLoginSubmit(event) {
    event.preventDefault();
    clearAuthFeedback();
    const email = loginForm.elements.email.value.trim();
    const password = loginForm.elements.password.value;
    const fields = {};
    if (!email) fields.email = 'Email address is required.';
    if (!password) fields.password = 'Password is required.';
    if (Object.keys(fields).length) {
      showFieldErrors(loginForm, fields);
      return;
    }

    const submitBtn = loginForm.querySelector('button[type="submit"]');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Signing in…';
    try {
      if (!state.csrfToken) await loadSession();
      let res = await apiRequest('api/members/login.php', {
        method: 'POST',
        body: { email: email, password: password },
      });
      if (res.status === 403 && res.data && res.data.code === 'CSRF_INVALID') {
        res = await apiRequest('api/members/login.php', {
          method: 'POST',
          body: { email: email, password: password },
        });
      }
      if (!res.ok || !res.data || !res.data.authenticated) {
        if (res.data && res.data.fields) showFieldErrors(loginForm, res.data.fields);
        showAuthAlert((res.data && res.data.error) || 'Unable to sign in. Please try again.');
        return;
      }

      state.authenticated = true;
      state.member = res.data.member;
      state.ordersCache = null;
      markChoiceDismissed();
      loginForm.reset();
      syncSharedUI();
      closeDialog(authDialog);
      showToast('Welcome back, ' + state.member.name + '!');

      if (!state.returnToCheckoutAfterAuth) {
        openCenter('profile');
      }
      state.returnToCheckoutAfterAuth = false;
    } catch (err) {
      showAuthAlert('Network error. Please check your connection and try again.');
    } finally {
      submitBtn.disabled = false;
      submitBtn.textContent = 'Sign In';
    }
  }

  async function handleRegisterSubmit(event) {
    event.preventDefault();
    clearAuthFeedback();

    const name = registerForm.elements.name.value.trim();
    const email = registerForm.elements.email.value.trim();
    const phone = registerForm.elements.phone.value.trim();
    const password = registerForm.elements.password.value;
    const confirmPassword = registerForm.elements.confirm_password.value;

    const fields = {};
    if (!name) fields.name = 'Full name is required.';
    if (!email) fields.email = 'Email address is required.';
    if (!phone) fields.phone = 'Phone number is required.';
    if (password.length < 8 || password.length > 72) fields.password = 'Password must be 8–72 characters.';
    if (password !== confirmPassword) fields.confirm_password = 'Passwords do not match.';

    if (Object.keys(fields).length) {
      showFieldErrors(registerForm, fields);
      return;
    }

    const submitBtn = registerForm.querySelector('button[type="submit"]');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Creating account…';
    try {
      if (!state.csrfToken) await loadSession();
      let res = await apiRequest('api/members/register.php', {
        method: 'POST',
        body: {
          name: name,
          email: email,
          phone: phone,
          password: password,
          confirm_password: confirmPassword,
        },
      });
      if (res.status === 403 && res.data && res.data.code === 'CSRF_INVALID') {
        res = await apiRequest('api/members/register.php', {
          method: 'POST',
          body: {
            name: name,
            email: email,
            phone: phone,
            password: password,
            confirm_password: confirmPassword,
          },
        });
      }
      if (!res.ok || !res.data || !res.data.authenticated) {
        if (res.data && res.data.fields) showFieldErrors(registerForm, res.data.fields);
        showAuthAlert((res.data && res.data.error) || 'Could not create your account. Please review the form.');
        return;
      }

      state.authenticated = true;
      state.member = res.data.member;
      state.ordersCache = null;
      markChoiceDismissed();
      registerForm.reset();
      syncSharedUI();
      closeDialog(authDialog);
      showToast('Account created! Welcome aboard, ' + state.member.name + '!');

      if (!state.returnToCheckoutAfterAuth) {
        openCenter('profile');
      }
      state.returnToCheckoutAfterAuth = false;
    } catch (err) {
      showAuthAlert('Network error. Please check your connection and try again.');
    } finally {
      submitBtn.disabled = false;
      submitBtn.textContent = 'Create Free Account';
    }
  }

  if (loginForm) loginForm.addEventListener('submit', handleLoginSubmit);
  if (registerForm) registerForm.addEventListener('submit', handleRegisterSubmit);

  // ── Member Center ──
  const centerAlert = document.getElementById('member-center-alert');
  const tabProfilePanel = document.getElementById('member-tab-profile');
  const tabPointsPanel = document.getElementById('member-tab-points');
  const tabOrdersPanel = document.getElementById('member-tab-orders');
  const ordersListView = document.getElementById('member-orders-list-view');
  const orderDetailView = document.getElementById('member-order-detail-view');

  function showCenterAlert(message) {
    if (!centerAlert) return;
    centerAlert.textContent = message;
    centerAlert.hidden = !message;
  }

  function renderRewardsSummary(balanceInput, rewardsData) {
    const balance = Math.max(0, Number(rewardsData ? rewardsData.points_balance : balanceInput) || 0);
    const threshold = Number(rewardsData && rewardsData.redeem_threshold) || 10;
    const rewardValue = Number(rewardsData && rewardsData.redeem_value_ntd) || 30;
    const canRedeem = balance >= threshold;
    const progressPoints = canRedeem ? threshold : balance;
    const pointsNeeded = canRedeem ? 0 : (threshold - balance);
    const pct = Math.min(100, Math.round((progressPoints / threshold) * 100));

    const balEl = document.getElementById('member-points-balance');
    const ratioEl = document.getElementById('member-points-ratio');
    const barEl = document.getElementById('member-points-bar-fill');
    const copyEl = document.getElementById('member-points-progress-copy');
    const badgeEl = document.getElementById('member-rewards-status-badge');
    const stampsEl = document.getElementById('member-points-stamps');
    const histBadgeEl = document.getElementById('member-points-history-badge');

    if (balEl) balEl.textContent = String(balance);
    if (ratioEl) ratioEl.textContent = progressPoints + ' / ' + threshold + ' pts';
    if (barEl) barEl.style.width = pct + '%';
    if (histBadgeEl) histBadgeEl.textContent = balance + (balance === 1 ? ' pt available' : ' pts available');
    if (badgeEl) {
      badgeEl.innerHTML = canRedeem
        ? '<i class="fa fa-check-circle" aria-hidden="true"></i> Ready for NT$' + rewardValue + ' Off!'
        : '<i class="fa fa-star" aria-hidden="true"></i> ' + pointsNeeded + ' more ' + (pointsNeeded === 1 ? 'pt' : 'pts') + ' to reward';
    }
    if (copyEl) {
      copyEl.textContent = canRedeem
        ? 'You have ' + balance + ' pts! You can redeem 10 pts for NT$' + rewardValue + ' off at checkout (combinable with 10% member discount).'
        : 'Only ' + pointsNeeded + ' more ' + (pointsNeeded === 1 ? 'point' : 'points') + ' to unlock NT$' + rewardValue + ' off your next eligible order. Points never expire!';
    }
    if (stampsEl) {
      stampsEl.replaceChildren();
      for (let i = 1; i <= threshold; i++) {
        const bubble = document.createElement('span');
        bubble.className = 'tb-point-bubble' + (i <= progressPoints ? ' is-filled' : '');
        bubble.textContent = i <= progressPoints ? '★' : String(i);
        stampsEl.appendChild(bubble);
      }
    }
  }

  function setCenterTab(tab) {
    state.activeCenterTab = (tab === 'orders' || tab === 'points') ? tab : 'profile';
    centerDialog.querySelectorAll('[data-center-tab]').forEach(function (btn) {
      const active = btn.dataset.centerTab === state.activeCenterTab;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', String(active));
    });
    if (tabProfilePanel) tabProfilePanel.hidden = state.activeCenterTab !== 'profile';
    if (tabPointsPanel) tabPointsPanel.hidden = state.activeCenterTab !== 'points';
    if (tabOrdersPanel) tabOrdersPanel.hidden = state.activeCenterTab !== 'orders';
    if (state.activeCenterTab === 'orders') {
      if (orderDetailView) orderDetailView.hidden = true;
      if (ordersListView) ordersListView.hidden = false;
      loadMemberOrders(state.ordersPage);
    } else if (state.activeCenterTab === 'points') {
      loadMemberPoints(1);
    } else {
      loadMemberProfile();
    }
  }

  centerDialog.querySelectorAll('[data-center-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      setCenterTab(btn.dataset.centerTab);
    });
  });

  centerDialog.querySelectorAll('[data-center-tab-jump]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      setCenterTab(btn.dataset.centerTabJump);
    });
  });

  function renderProfile(member, orderCount, rewardsData) {
    const greeting = document.getElementById('member-center-greeting');
    const nameEl = document.getElementById('member-profile-name');
    const emailEl = document.getElementById('member-profile-email');
    const phoneEl = document.getElementById('member-profile-phone');
    const sinceEl = document.getElementById('member-profile-since');
    const ordersBadge = document.getElementById('member-profile-order-count');

    if (greeting) greeting.textContent = 'Ahoy, ' + member.name + '!';
    if (nameEl) nameEl.textContent = member.name;
    if (emailEl) emailEl.textContent = member.email;
    if (phoneEl) phoneEl.textContent = member.phone;
    if (sinceEl) sinceEl.textContent = member.created_at ? member.created_at.split(' ')[0] : 'Today';
    if (ordersBadge) {
      const count = Number(orderCount || 0);
      ordersBadge.textContent = count + (count === 1 ? ' order' : ' orders');
    }
    renderRewardsSummary(member.points_balance || 0, rewardsData);
  }

  async function loadMemberProfile() {
    showCenterAlert('');
    if (state.member) renderProfile(state.member, state.ordersTotal);
    try {
      const res = await apiRequest('api/members/profile.php');
      if (res.status === 401) {
        handleSessionExpired();
        return;
      }
      if (!res.ok || !res.data || !res.data.member) {
        showCenterAlert((res.data && res.data.error) || 'Unable to load your profile right now.');
        return;
      }
      state.member = res.data.member;
      state.ordersTotal = Number(res.data.order_count || 0);
      renderProfile(state.member, state.ordersTotal, res.data.rewards);
      syncSharedUI();
    } catch (err) {
      showCenterAlert('Network error while loading your profile.');
    }
  }

  async function loadMemberPoints(page) {
    const container = document.getElementById('member-points-history-list');
    const pagination = document.getElementById('member-points-pagination');
    if (!container) return;
    showCenterAlert('');
    container.replaceChildren();
    const loading = document.createElement('p');
    loading.className = 'tb-muted';
    loading.textContent = 'Loading your point history…';
    container.appendChild(loading);
    if (pagination) pagination.hidden = true;

    try {
      const targetPage = Math.max(1, Number(page || 1));
      const res = await apiRequest('api/members/points.php?page=' + targetPage);
      if (res.status === 401) {
        handleSessionExpired();
        return;
      }
      if (!res.ok || !res.data || !Array.isArray(res.data.history)) {
        container.replaceChildren();
        showCenterAlert((res.data && res.data.error) || 'Could not load your point history.');
        return;
      }
      if (state.member && res.data.rewards) {
        state.member.points_balance = Number(res.data.rewards.points_balance || 0);
        renderRewardsSummary(state.member.points_balance, res.data.rewards);
      }
      renderPointsHistory(res.data.history, res.data.page, res.data.pages);
    } catch (err) {
      container.replaceChildren();
      showCenterAlert('Network error while loading your point history.');
    }
  }

  function renderPointsHistory(history, page, pages) {
    const container = document.getElementById('member-points-history-list');
    const pagination = document.getElementById('member-points-pagination');
    if (!container) return;
    container.replaceChildren();

    if (!history.length) {
      const empty = document.createElement('div');
      empty.className = 'tb-orders-empty';
      const img = document.createElement('img');
      img.src = 'assets/images/treasure.png';
      img.alt = '';
      const heading = document.createElement('h3');
      heading.textContent = 'No point activity yet!';
      const desc = document.createElement('p');
      desc.textContent = 'Earn 1 point for every NT$100 spent on eligible food & drinks (after discounts). Collect 10 points for NT$30 off!';
      const browseBtn = document.createElement('button');
      browseBtn.type = 'button';
      browseBtn.className = 'tb-order-view-btn';
      browseBtn.textContent = 'Explore Menu';
      browseBtn.addEventListener('click', function () {
        closeDialog(centerDialog);
        const menuEl = document.getElementById('portfolio');
        if (menuEl) menuEl.scrollIntoView({ behavior: 'smooth' });
      });
      empty.append(img, heading, desc, browseBtn);
      container.appendChild(empty);
      if (pagination) pagination.hidden = true;
      return;
    }

    history.forEach(function (entry) {
      const row = document.createElement('article');
      row.className = 'tb-point-row';

      const main = document.createElement('div');
      main.className = 'tb-point-row-main';
      const title = document.createElement('span');
      title.className = 'tb-point-row-title';
      title.textContent = entry.note || (
        entry.event_type === 'redeem'
          ? 'Points Redeemed'
          : (entry.event_type === 'reversal' ? 'Points Refunded' : 'Points Earned')
      );

      const meta = document.createElement('div');
      meta.className = 'tb-point-row-meta';
      const timeSpan = document.createElement('span');
      timeSpan.textContent = (entry.created_at || '—') + ' (Taipei)';
      const balSpan = document.createElement('span');
      balSpan.textContent = 'Balance: ' + entry.balance_after + ' pts';
      const orderBtn = document.createElement('button');
      orderBtn.type = 'button';
      orderBtn.className = 'tb-member-link-btn';
      orderBtn.style.fontSize = '0.82rem';
      orderBtn.textContent = 'Order #' + entry.order_id;
      orderBtn.addEventListener('click', function () {
        setCenterTab('orders');
        loadMemberOrderDetail(entry.order_id);
      });
      meta.append(timeSpan, balSpan, orderBtn);
      main.append(title, meta);

      const delta = document.createElement('span');
      const deltaNum = Number(entry.points_delta);
      const isEarn = deltaNum > 0;
      delta.className = 'tb-point-delta ' + (isEarn ? 'is-earn' : 'is-redeem');
      delta.textContent = (isEarn ? '+' : '') + deltaNum + (Math.abs(deltaNum) === 1 ? ' pt' : ' pts');

      row.append(main, delta);
      container.appendChild(row);
    });

    if (pagination) {
      pagination.hidden = pages <= 1;
      if (pages > 1) {
        pagination.replaceChildren();
        const prev = document.createElement('button');
        prev.type = 'button';
        prev.textContent = '← Previous';
        prev.disabled = page <= 1;
        prev.addEventListener('click', function () { loadMemberPoints(page - 1); });

        const info = document.createElement('span');
        info.textContent = 'Page ' + page + ' of ' + pages;

        const next = document.createElement('button');
        next.type = 'button';
        next.textContent = 'Next →';
        next.disabled = page >= pages;
        next.addEventListener('click', function () { loadMemberPoints(page + 1); });

        pagination.append(prev, info, next);
      }
    }
  }

  async function loadMemberOrders(page) {
    const container = document.getElementById('member-orders-list');
    const pagination = document.getElementById('member-orders-pagination');
    if (!container) return;
    showCenterAlert('');
    container.replaceChildren();
    const loading = document.createElement('p');
    loading.className = 'tb-muted';
    loading.textContent = 'Loading your orders…';
    container.appendChild(loading);
    if (pagination) pagination.hidden = true;

    try {
      const targetPage = Math.max(1, Number(page || 1));
      const res = await apiRequest('api/members/orders.php?page=' + targetPage);
      if (res.status === 401) {
        handleSessionExpired();
        return;
      }
      if (!res.ok || !res.data || !Array.isArray(res.data.orders)) {
        container.replaceChildren();
        showCenterAlert((res.data && res.data.error) || 'Could not load your orders.');
        return;
      }

      state.ordersPage = res.data.page;
      state.ordersPages = res.data.pages;
      state.ordersTotal = res.data.total;
      state.ordersCache = res.data.orders;
      renderOrdersList(res.data.orders, res.data.page, res.data.pages, res.data.total);
    } catch (err) {
      container.replaceChildren();
      showCenterAlert('Network error while loading your order history.');
    }
  }

  function renderOrdersList(orders, page, pages, total) {
    const container = document.getElementById('member-orders-list');
    const pagination = document.getElementById('member-orders-pagination');
    const countLabel = document.getElementById('member-orders-count-label');
    if (!container) return;

    if (countLabel) {
      countLabel.textContent = total + (total === 1 ? ' order placed' : ' orders placed');
    }
    container.replaceChildren();

    if (!orders.length) {
      const empty = document.createElement('div');
      empty.className = 'tb-orders-empty';
      const img = document.createElement('img');
      img.src = 'assets/images/submarine1.png';
      img.alt = '';
      const heading = document.createElement('h3');
      heading.textContent = 'No orders on deck yet!';
      const desc = document.createElement('p');
      desc.textContent = 'When you place an order while signed in, it will appear right here with full dish, drink, and utensil details.';
      const browseBtn = document.createElement('button');
      browseBtn.type = 'button';
      browseBtn.className = 'tb-order-view-btn';
      browseBtn.textContent = 'Explore Menu';
      browseBtn.addEventListener('click', function () {
        closeDialog(centerDialog);
        const menuEl = document.getElementById('portfolio');
        if (menuEl) menuEl.scrollIntoView({ behavior: 'smooth' });
      });
      empty.append(img, heading, desc, browseBtn);
      container.appendChild(empty);
      if (pagination) pagination.hidden = true;
      return;
    }

    function makeStatusBadge(status, isPreorder) {
      const wrap = document.createElement('span');
      wrap.className = 'tb-order-status-group';
      const st = document.createElement('span');
      if (status === 'cancelled') {
        st.className = 'tb-order-status-pill is-cancelled';
        st.textContent = 'Cancelled';
      } else if (status === 'completed') {
        st.className = 'tb-order-status-pill is-completed';
        st.textContent = 'Completed';
      } else {
        st.className = 'tb-order-status-pill is-placed';
        st.textContent = 'Placed';
      }
      wrap.appendChild(st);
      if (isPreorder) {
        const pre = document.createElement('span');
        pre.className = 'tb-order-status-pill is-preorder';
        pre.textContent = 'Preorder';
        wrap.appendChild(pre);
      }
      return wrap;
    }

    orders.forEach(function (order) {
      const orderStatus = order.order_status || 'placed';
      const isCancelled = orderStatus === 'cancelled';
      const isPreorder = Boolean(order.is_preorder);
      const pointsCredited = order.points_credited !== false;

      const card = document.createElement('article');
      card.className = 'tb-order-card' + (isCancelled ? ' is-cancelled' : '');
      card.dataset.orderId = String(order.id);
      card.dataset.orderStatus = orderStatus;

      const top = document.createElement('div');
      top.className = 'tb-order-card-top';
      const leftGroup = document.createElement('span');
      leftGroup.className = 'tb-order-id-group';
      const idEl = document.createElement('span');
      idEl.className = 'tb-order-id';
      idEl.textContent = 'Order #' + order.id;
      leftGroup.append(idEl, makeStatusBadge(orderStatus, isPreorder));

      const rightGroup = document.createElement('span');
      rightGroup.style.display = 'inline-flex';
      rightGroup.style.alignItems = 'center';
      rightGroup.style.gap = '8px';
      if (!isCancelled && Number(order.points_earned || 0) > 0) {
        const ptPill = document.createElement('span');
        ptPill.className = 'tb-tide-badge';
        ptPill.textContent = pointsCredited
          ? ('+' + order.points_earned + ' pts')
          : ('Est. +' + order.points_earned + ' pts');
        rightGroup.appendChild(ptPill);
      }
      const totalEl = document.createElement('span');
      totalEl.className = 'tb-order-total';
      totalEl.textContent = money(order.total_amount);
      rightGroup.appendChild(totalEl);
      top.append(leftGroup, rightGroup);

      const meta = document.createElement('div');
      meta.className = 'tb-order-meta';
      [
        ['fa-calendar', 'Ordered: ' + (order.created_at || '—')],
        ['fa-map-marker', order.delivery_location],
        ['fa-clock-o', 'Pickup: ' + (order.pickup_time || 'Not scheduled') + ' (Taipei)'],
        ['fa-cutlery', order.item_count + (order.item_count === 1 ? ' item' : ' items')],
      ].forEach(function ([iconClass, text]) {
        const span = document.createElement('span');
        const icon = document.createElement('i');
        icon.className = 'fa ' + iconClass;
        icon.setAttribute('aria-hidden', 'true');
        span.append(icon, document.createTextNode(' ' + text));
        meta.appendChild(span);
      });

      const actions = document.createElement('div');
      actions.className = 'tb-order-card-actions';
      const recipient = document.createElement('span');
      recipient.className = 'tb-muted';
      if (order.can_cancel && order.cancel_deadline) {
        recipient.textContent = 'Free cancel before ' + order.cancel_deadline + ' (Taipei)';
      } else if (isCancelled) {
        recipient.textContent = 'Cancelled' + (order.cancelled_at ? ' · ' + order.cancelled_at : '');
      } else {
        recipient.textContent = 'Pickup contact: ' + (order.customer_name || 'Member');
      }

      const btnGroup = document.createElement('div');
      btnGroup.className = 'tb-order-card-btns';
      if (order.can_cancel) {
        const cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'tb-order-cancel-btn is-compact';
        cancelBtn.textContent = 'Cancel Order';
        cancelBtn.addEventListener('click', function () {
          cancelMemberOrder(order, cancelBtn, false);
        });
        btnGroup.appendChild(cancelBtn);
      }
      const viewBtn = document.createElement('button');
      viewBtn.type = 'button';
      viewBtn.className = 'tb-order-view-btn';
      viewBtn.innerHTML = 'View Details <i class="fa fa-arrow-right" aria-hidden="true"></i>';
      viewBtn.addEventListener('click', function () {
        loadMemberOrderDetail(order.id);
      });
      btnGroup.appendChild(viewBtn);
      actions.append(recipient, btnGroup);

      card.append(top, meta, actions);
      container.appendChild(card);
    });

    if (pagination) {
      pagination.hidden = pages <= 1;
      if (pages > 1) {
        pagination.replaceChildren();
        const prev = document.createElement('button');
        prev.type = 'button';
        prev.textContent = '← Previous';
        prev.disabled = page <= 1;
        prev.addEventListener('click', function () { loadMemberOrders(page - 1); });

        const info = document.createElement('span');
        info.textContent = 'Page ' + page + ' of ' + pages;

        const next = document.createElement('button');
        next.type = 'button';
        next.textContent = 'Next →';
        next.disabled = page >= pages;
        next.addEventListener('click', function () { loadMemberOrders(page + 1); });

        pagination.append(prev, info, next);
      }
    }
  }

  async function cancelMemberOrder(order, triggerBtn, inDetailView) {
    const spent = Number(order.points_spent || 0);
    const earned = Number(order.points_earned || 0);
    const parts = [
      'Are you sure you want to cancel Order #' + order.id + '?',
      'Scheduled pickup: ' + (order.pickup_time || 'N/A') + ' (Asia/Taipei)',
    ];
    if (spent > 0) {
      parts.push('Your ' + spent + ' redeemed points will be refunded to your balance.');
    }
    if (earned > 0 && order.points_credited === false) {
      parts.push('Pending expected points (+' + earned + ' pts) will not be earned.');
    }
    parts.push('This action cannot be undone.');

    if (!window.confirm(parts.join('\n\n'))) {
      return;
    }

    if (triggerBtn) {
      triggerBtn.disabled = true;
      triggerBtn.textContent = 'Cancelling…';
    }
    showCenterAlert('');

    try {
      if (!state.csrfToken) await loadSession({ showEntryModalIfGuest: false });
      let res = await apiRequest('api/members/order-cancel.php', {
        method: 'POST',
        body: { order_id: order.id },
      });
      if (res.status === 403 && res.data && res.data.code === 'CSRF_INVALID') {
        res = await apiRequest('api/members/order-cancel.php', {
          method: 'POST',
          body: { order_id: order.id },
        });
      }
      if (res.status === 401) {
        handleSessionExpired();
        return;
      }
      if (!res.ok || !res.data) {
        showCenterAlert((res.data && res.data.error) || 'Unable to cancel this order.');
        if (triggerBtn) {
          triggerBtn.disabled = false;
          triggerBtn.textContent = 'Cancel Order';
        }
        return;
      }

      // Sync member points balance, My Orders, and Point History immediately.
      if (state.member && typeof res.data.points_balance_after === 'number') {
        state.member.points_balance = res.data.points_balance_after;
        syncSharedUI();
      } else {
        await loadSession({ showEntryModalIfGuest: false });
      }
      state.ordersCache = null;
      showToast(res.data.message || ('Order #' + order.id + ' has been cancelled.'));

      if (inDetailView) {
        await loadMemberOrderDetail(order.id);
      } else {
        await loadMemberOrders(state.ordersPage);
      }
      loadMemberPoints(1);
    } catch (err) {
      showCenterAlert('Network error while cancelling your order. Please try again.');
      if (triggerBtn) {
        triggerBtn.disabled = false;
        triggerBtn.textContent = 'Cancel Order';
      }
    }
  }

  async function loadMemberOrderDetail(orderId) {
    const content = document.getElementById('member-order-detail-content');
    if (!content || !ordersListView || !orderDetailView) return;
    showCenterAlert('');
    ordersListView.hidden = true;
    orderDetailView.hidden = false;
    content.replaceChildren();
    const loading = document.createElement('p');
    loading.className = 'tb-muted';
    loading.textContent = 'Loading order #' + orderId + '…';
    content.appendChild(loading);

    try {
      const res = await apiRequest('api/members/order-detail.php?id=' + encodeURIComponent(String(orderId)));
      if (res.status === 401) {
        handleSessionExpired();
        return;
      }
      if (!res.ok || !res.data || !res.data.order) {
        content.replaceChildren();
        showCenterAlert((res.data && res.data.error) || 'Order details could not be loaded.');
        return;
      }
      renderOrderDetail(res.data.order);
    } catch (err) {
      content.replaceChildren();
      showCenterAlert('Network error while loading order details.');
    }
  }

  function renderOrderDetail(order) {
    const content = document.getElementById('member-order-detail-content');
    if (!content) return;
    content.replaceChildren();

    const orderStatus = order.order_status || 'placed';
    const isCancelled = orderStatus === 'cancelled';
    const isCompleted = orderStatus === 'completed';
    const isPreorder = Boolean(order.is_preorder);
    const pointsCredited = order.points_credited !== false;

    const card = document.createElement('div');
    card.className = 'tb-order-detail-card';

    const head = document.createElement('div');
    head.className = 'tb-order-card-top';
    const titleWrap = document.createElement('div');
    titleWrap.className = 'tb-order-id-group';
    const title = document.createElement('h3');
    title.style.margin = '0';
    title.textContent = 'Order #' + order.id;
    const statusPill = document.createElement('span');
    if (isCancelled) {
      statusPill.className = 'tb-order-status-pill is-cancelled';
      statusPill.textContent = 'Cancelled';
    } else if (isCompleted) {
      statusPill.className = 'tb-order-status-pill is-completed';
      statusPill.textContent = 'Completed';
    } else {
      statusPill.className = 'tb-order-status-pill is-placed';
      statusPill.textContent = 'Placed';
    }
    titleWrap.append(title, statusPill);
    if (isPreorder) {
      const prePill = document.createElement('span');
      prePill.className = 'tb-order-status-pill is-preorder';
      prePill.textContent = 'Advance Preorder';
      titleWrap.appendChild(prePill);
    }

    const dateBadge = document.createElement('span');
    dateBadge.className = 'tb-tide-badge';
    dateBadge.textContent = 'Placed ' + (order.created_at || '—') + ' (Taipei)';
    head.append(titleWrap, dateBadge);
    card.appendChild(head);

    // Pickup & Contact info
    const pickupSec = document.createElement('div');
    pickupSec.className = 'tb-order-detail-section';
    const pickupHeading = document.createElement('h4');
    pickupHeading.textContent = 'Pickup Information';
    const dl = document.createElement('dl');
    dl.className = 'tb-profile-grid';
    const pickupFacts = [
      ['Contact Name', order.customer_name || 'Not provided'],
      ['Phone Number', order.phone || 'Not provided'],
      ['Pickup Location', order.delivery_location],
      ['Pickup Date & Time (Taipei)', order.pickup_time || 'Not scheduled'],
    ];
    if (isCompleted && order.completed_at) {
      pickupFacts.push(['Pickup Completed (Taipei)', order.completed_at]);
    }
    if (isCancelled && order.cancelled_at) {
      pickupFacts.push(['Cancelled At (Taipei)', order.cancelled_at]);
    }
    pickupFacts.forEach(function ([label, value]) {
      const box = document.createElement('div');
      box.className = 'tb-profile-item';
      const dt = document.createElement('dt');
      dt.textContent = label;
      const dd = document.createElement('dd');
      dd.textContent = value;
      box.append(dt, dd);
      dl.appendChild(box);
    });
    pickupSec.append(pickupHeading, dl);
    if (order.notes) {
      const notesBox = document.createElement('p');
      notesBox.className = 'tb-profile-note';
      const strong = document.createElement('strong');
      strong.textContent = 'Order Notes: ';
      notesBox.append(strong, document.createTextNode(order.notes));
      pickupSec.appendChild(notesBox);
    }
    card.appendChild(pickupSec);

    // Cancellation Policy / Action Box (P20)
    const cancelBox = document.createElement('div');
    cancelBox.className = 'tb-order-cancel-box' + (isCancelled ? ' is-cancelled' : '');
    const cancelCopy = document.createElement('div');
    cancelCopy.className = 'tb-order-cancel-copy';
    const cancelTitle = document.createElement('strong');
    const cancelDesc = document.createElement('p');
    if (order.can_cancel) {
      cancelTitle.textContent = 'Need to cancel this order?';
      cancelDesc.textContent = 'Free cancellation deadline: ' + (order.cancel_deadline || '24 hours before pickup') + ' (Asia/Taipei).' +
        (Number(order.points_spent || 0) > 0 ? ' Your ' + order.points_spent + ' redeemed points will be refunded automatically.' : '');
      cancelCopy.append(cancelTitle, cancelDesc);
      const cancelBtn = document.createElement('button');
      cancelBtn.type = 'button';
      cancelBtn.className = 'tb-order-cancel-btn';
      cancelBtn.textContent = 'Cancel Order';
      cancelBtn.addEventListener('click', function () {
        cancelMemberOrder(order, cancelBtn, true);
      });
      cancelBox.append(cancelCopy, cancelBtn);
    } else {
      cancelTitle.textContent = isCancelled
        ? 'Order Cancelled'
        : (isCompleted ? 'Order Completed' : 'Cancellation Unavailable');
      let reasonText = order.cancel_reason || 'This order cannot be cancelled.';
      if (!isCancelled && !isCompleted && order.cancel_deadline) {
        reasonText += ' (Deadline was ' + order.cancel_deadline + ' Taipei.)';
      }
      cancelDesc.textContent = reasonText;
      cancelCopy.append(cancelTitle, cancelDesc);
      cancelBox.appendChild(cancelCopy);
    }
    card.appendChild(cancelBox);

    // Items & Drinks
    const itemsSec = document.createElement('div');
    itemsSec.className = 'tb-order-detail-section';
    const itemsHeading = document.createElement('h4');
    itemsHeading.textContent = 'Dishes & Drinks';
    const itemsList = document.createElement('div');
    itemsList.className = 'tb-detail-lines';
    (order.items || []).forEach(function (item) {
      const line = document.createElement('div');
      line.className = 'tb-detail-line';
      const main = document.createElement('div');
      main.className = 'tb-detail-line-main';
      const titleEl = document.createElement('span');
      titleEl.className = 'tb-detail-line-title';
      titleEl.textContent = item.food_name + ' × ' + item.quantity;

      const subEl = document.createElement('span');
      subEl.className = 'tb-detail-line-sub';
      const parts = ['Base ' + money(item.unit_price)];
      if (item.drink_choice !== null) {
        const drinkLabel = item.drink_name || 'No Drink';
        parts.push('Drink: ' + drinkLabel + (item.drink_upgrade_unit_price > 0 ? ' (+' + money(item.drink_upgrade_unit_price) + ')' : ''));
      }
      subEl.textContent = parts.join(' · ');

      const priceEl = document.createElement('span');
      priceEl.className = 'tb-detail-line-price';
      priceEl.textContent = money(item.line_total);
      main.append(titleEl, subEl);
      line.append(main, priceEl);
      itemsList.appendChild(line);
    });
    itemsSec.append(itemsHeading, itemsList);
    card.appendChild(itemsSec);

    // Utensils
    const utensilsSec = document.createElement('div');
    utensilsSec.className = 'tb-order-detail-section';
    const utensilsHeading = document.createElement('h4');
    utensilsHeading.textContent = 'Utensils';
    if (order.utensils && order.utensils.length > 0) {
      const uList = document.createElement('div');
      uList.className = 'tb-detail-lines';
      order.utensils.forEach(function (u) {
        const line = document.createElement('div');
        line.className = 'tb-detail-line';
        const main = document.createElement('div');
        main.className = 'tb-detail-line-main';
        const t = document.createElement('span');
        t.className = 'tb-detail-line-title';
        t.textContent = u.name + ' × ' + u.quantity;
        const s = document.createElement('span');
        s.className = 'tb-detail-line-sub';
        s.textContent = money(u.unit_price) + ' each';
        const p = document.createElement('span');
        p.className = 'tb-detail-line-price';
        p.textContent = money(u.line_total);
        main.append(t, s);
        line.append(main, p);
        uList.appendChild(line);
      });
      utensilsSec.append(utensilsHeading, uList);
    } else {
      const none = document.createElement('p');
      none.className = 'tb-muted';
      none.style.margin = '0';
      none.textContent = 'No paid utensils requested — thank you for protecting our oceans!';
      utensilsSec.append(utensilsHeading, none);
    }
    card.appendChild(utensilsSec);

    // Totals & Points Status
    const totals = document.createElement('div');
    totals.className = 'tb-detail-totals';
    const foodAndDrinks = Math.max(0, Number(order.subtotal || 0) - Number(order.utensil_amount || 0));
    const rows = [
      ['Food & Drinks', money(foodAndDrinks)],
    ];
    if (Number(order.member_discount_amount || 0) > 0) {
      rows.push(['Member Discount (10%)', '−' + money(order.member_discount_amount)]);
    }
    if (Number(order.points_discount_amount || 0) > 0) {
      rows.push([
        'Points Redeemed (' + Number(order.points_spent || 0) + ' pts' + (isCancelled ? ' · Refunded' : '') + ')',
        '−' + money(order.points_discount_amount),
      ]);
    }
    if (Number(order.discount_amount || 0) > 0 && Number(order.member_discount_amount || 0) === 0 && Number(order.points_discount_amount || 0) === 0) {
      rows.push(['Discount', '−' + money(order.discount_amount)]);
    }
    rows.push(['Utensils', money(order.utensil_amount)]);
    rows.push(['Original Subtotal', money(order.subtotal)]);
    rows.forEach(function ([label, val]) {
      const r = document.createElement('div');
      r.className = 'tb-detail-total-row';
      const l = document.createElement('span');
      l.textContent = label;
      const v = document.createElement('strong');
      v.textContent = val;
      r.append(l, v);
      totals.appendChild(r);
    });
    const grand = document.createElement('div');
    grand.className = 'tb-detail-total-row is-grand';
    const gl = document.createElement('span');
    gl.textContent = 'Order Total';
    const gv = document.createElement('strong');
    gv.textContent = money(order.total_amount);
    grand.append(gl, gv);
    totals.appendChild(grand);

    if (Number(order.pricing_version || 1) >= 3 || Number(order.points_earned || 0) > 0) {
      const earnRow = document.createElement('div');
      earnRow.className = 'tb-detail-total-row';
      const el = document.createElement('span');
      const ev = document.createElement('strong');
      const pts = Number(order.points_earned || 0);
      if (isCancelled) {
        earnRow.style.color = '#8a4a42';
        el.textContent = 'Reward Points';
        ev.textContent = 'Not earned (cancelled)';
      } else if (!pointsCredited) {
        earnRow.style.color = '#0b5d78';
        el.textContent = 'Expected Points (Pending pickup)';
        ev.textContent = '+' + pts + (pts === 1 ? ' pt' : ' pts');
      } else {
        earnRow.style.color = '#137455';
        el.textContent = 'Reward Points Earned';
        ev.textContent = '+' + pts + (pts === 1 ? ' pt' : ' pts');
      }
      earnRow.append(el, ev);
      totals.appendChild(earnRow);
    }
    if (isCancelled && Number(order.points_spent || 0) > 0) {
      const refRow = document.createElement('div');
      refRow.className = 'tb-detail-total-row';
      refRow.style.color = '#137455';
      const rl = document.createElement('span');
      rl.textContent = 'Redeemed Points Refunded';
      const rv = document.createElement('strong');
      rv.textContent = '+' + Number(order.points_spent) + ' pts';
      refRow.append(rl, rv);
      totals.appendChild(refRow);
    }
    card.appendChild(totals);

    content.appendChild(card);
  }

  const backToOrdersBtn = document.getElementById('member-order-detail-back');
  if (backToOrdersBtn) {
    backToOrdersBtn.addEventListener('click', function () {
      if (orderDetailView) orderDetailView.hidden = true;
      if (ordersListView) ordersListView.hidden = false;
    });
  }

  function handleSessionExpired() {
    state.authenticated = false;
    state.member = null;
    state.ordersCache = null;
    syncSharedUI();
    closeDialog(centerDialog);
    openAuth('login');
    showAuthAlert('Your session has expired. Please sign in again.');
  }

  async function openCenter(tab) {
    if (!state.loaded) await loadSession();
    if (!state.authenticated) {
      openAuth('login');
      return;
    }
    if (state.member) renderProfile(state.member, state.ordersTotal);
    closeDialog(choiceDialog);
    closeDialog(authDialog);
    openDialog(centerDialog);
    setCenterTab(tab || 'profile');
  }

  async function logout() {
    try {
      if (!state.csrfToken) await loadSession();
      let res = await apiRequest('api/members/logout.php', { method: 'POST', body: {} });
      if (res.status === 403 && res.data && res.data.code === 'CSRF_INVALID') {
        res = await apiRequest('api/members/logout.php', { method: 'POST', body: {} });
      }
      state.authenticated = false;
      state.member = null;
      state.ordersCache = null;
      state.ordersTotal = 0;
      markChoiceDismissed();
      closeDialog(centerDialog);
      syncSharedUI();
      showToast('You have signed out. You can still order as a guest anytime!');
    } catch (err) {
      showCenterAlert('Unable to sign out right now. Please try again.');
    }
  }

  // ── Dialog Backdrop & Escape / Close Wiring ──
  [choiceDialog, authDialog, centerDialog].forEach(function (dialog) {
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) {
        if (dialog === choiceDialog) markChoiceDismissed();
        closeDialog(dialog);
      }
    });
    dialog.addEventListener('cancel', function () {
      if (dialog === choiceDialog) markChoiceDismissed();
    });
  });

  document.querySelectorAll('[data-close-member-dialog]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const target = document.getElementById(btn.dataset.closeMemberDialog);
      if (target === choiceDialog) markChoiceDismissed();
      closeDialog(target);
    });
  });

  // Delegated listener for shared declarative triggers (works for B's UI AND A's future Header/Sidebar/Rewards buttons!)
  document.addEventListener('click', function (event) {
    const trigger = event.target.closest('[data-member-action]');
    if (!trigger) return;
    const action = trigger.dataset.memberAction;
    if (action === 'choice') {
      event.preventDefault();
      if (state.authenticated) openCenter('profile');
      else openDialog(choiceDialog);
    } else if (action === 'login') {
      event.preventDefault();
      markChoiceDismissed();
      openAuth('login', { fromCheckout: trigger.dataset.memberFrom === 'checkout' });
    } else if (action === 'register') {
      event.preventDefault();
      markChoiceDismissed();
      openAuth('register', { fromCheckout: trigger.dataset.memberFrom === 'checkout' });
    } else if (action === 'guest') {
      event.preventDefault();
      markChoiceDismissed();
      closeDialog(choiceDialog);
      closeDialog(authDialog);
      showToast('Continuing as Guest — enjoy the menu!');
    } else if (action === 'center') {
      event.preventDefault();
      const tab = trigger.dataset.memberTab || 'profile';
      if (trigger.id === 'complete-member-orders') {
        closeDialog(document.getElementById('complete-dialog'));
      }
      openCenter(tab);
    } else if (action === 'logout') {
      event.preventDefault();
      logout();
    }
  });

  // Refresh order history cache and live points balance whenever a member completes a new order.
  window.addEventListener('tidebites:order-placed', function (ev) {
    state.ordersCache = null;
    if (state.authenticated) {
      if (!(ev.detail && ev.detail.idempotentReplay)) {
        state.ordersTotal += 1;
      }
      if (state.member && ev.detail && typeof ev.detail.pointsBalanceAfter === 'number') {
        state.member.points_balance = ev.detail.pointsBalanceAfter;
        syncSharedUI();
      } else {
        loadSession({ showEntryModalIfGuest: false });
      }
    }
  });

  function getSessionSnapshot() {
    return {
      loaded: state.loaded,
      authenticated: state.authenticated,
      member: state.member ? { ...state.member } : null,
    };
  }

  // Shared public interface for js/script.js and A's future integration.
  window.TideBitesMember = {
    openChoice: function () { openDialog(choiceDialog); },
    openLogin: function (opts) { openAuth('login', opts); },
    openRegister: function (opts) { openAuth('register', opts); },
    openCenter: function (tab) { return openCenter(tab); },
    logout: function () { return logout(); },
    reloadSession: function () { return loadSession({ showEntryModalIfGuest: false }); },
    getSession: getSessionSnapshot,
    isAuthenticated: function () { return state.authenticated; },
    getCsrfToken: function () { return state.csrfToken; },
  };

  // Load session on page entry and show ocean choice modal once per session for guests.
  loadSession({ showEntryModalIfGuest: true });
})();
