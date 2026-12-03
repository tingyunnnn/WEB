/* ===== TideBites Customer Feedback Integration (B-4) =====
   Shared integration layer for A's #feedback-form and #feedback-status.
   Handles guest & signed-in member submissions, member contact autofill,
   client/server validation, CSRF, idempotent request_token, and double-submit prevention.
   Remains safely idle with zero errors when #feedback-form is not yet present in the DOM. */
(function () {
  const ENDPOINT = 'api/feedback/submit.php';
  const MAX_NAME_LENGTH = 100;
  const MAX_MESSAGE_LENGTH = 1000;
  const CATEGORIES = [
    'Food Quality',
    'Delivery Service',
    'Website Experience',
    'Suggestions',
    'Others',
  ];

  const boundForms = new Set();

  function generateToken() {
    if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
      const bytes = new Uint8Array(16);
      window.crypto.getRandomValues(bytes);
      return 'fb_' + Array.from(bytes, function (b) {
        return b.toString(16).padStart(2, '0');
      }).join('');
    }
    return 'fb_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 12);
  }

  function isValidEmail(email) {
    if (!email || email.length > 254 || /\s/.test(email)) return false;
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
  }

  function getMemberSnapshot() {
    if (window.TideBitesMember && typeof window.TideBitesMember.getSession === 'function') {
      return window.TideBitesMember.getSession();
    }
    return { loaded: false, authenticated: false, member: null };
  }

  function getCsrfToken() {
    if (window.TideBitesMember && typeof window.TideBitesMember.getCsrfToken === 'function') {
      return window.TideBitesMember.getCsrfToken() || '';
    }
    return '';
  }

  function resolveForm(formOrSelector) {
    if (!formOrSelector) {
      return document.getElementById('feedback-form') || document.querySelector('[data-feedback-form]');
    }
    if (typeof formOrSelector === 'string') {
      return document.querySelector(formOrSelector);
    }
    return formOrSelector;
  }

  function findStatusElement(form) {
    if (!form) return null;
    return (
      form.querySelector('#feedback-status') ||
      form.querySelector('[data-feedback-status]') ||
      document.getElementById('feedback-status')
    );
  }

  function setStatus(statusEl, type, message) {
    if (!statusEl) return;
    statusEl.textContent = message || '';
    statusEl.hidden = !message;
    statusEl.dataset.status = type || '';
    statusEl.classList.toggle('is-success', type === 'success');
    statusEl.classList.toggle('is-error', type === 'error');
    statusEl.classList.toggle('is-submitting', type === 'submitting');
    statusEl.setAttribute('role', type === 'error' ? 'alert' : 'status');
  }

  function clearFieldErrors(form) {
    form.querySelectorAll('[data-feedback-error]').forEach(function (el) {
      el.textContent = '';
      el.hidden = true;
    });
    form.querySelectorAll('[aria-invalid="true"]').forEach(function (el) {
      el.removeAttribute('aria-invalid');
    });
  }

  function showFieldErrors(form, fields) {
    if (!fields || typeof fields !== 'object') return;
    Object.keys(fields).forEach(function (name) {
      const msg = fields[name];
      const input = form.querySelector('[name="' + CSS.escape(name) + '"]');
      if (input) input.setAttribute('aria-invalid', 'true');
      const errEl = form.querySelector('[data-feedback-error="' + CSS.escape(name) + '"]');
      if (errEl) {
        errEl.textContent = String(msg || '');
        errEl.hidden = !msg;
      }
    });
  }

  function populateCategories(selectEl) {
    if (!selectEl || selectEl.tagName !== 'SELECT') return;
    const existingValues = Array.from(selectEl.options)
      .map(function (o) { return o.value; })
      .filter(Boolean);
    const shouldPopulate = existingValues.length === 0 || selectEl.dataset.feedbackCategories === 'auto';
    if (!shouldPopulate) return;

    const current = selectEl.value;
    const placeholder = new Option('Choose a category', '');
    selectEl.replaceChildren(
      placeholder,
      ...CATEGORIES.map(function (cat) { return new Option(cat, cat); })
    );
    if (CATEGORIES.includes(current)) {
      selectEl.value = current;
    }
  }

  function syncMemberFields(form) {
    const target = resolveForm(form);
    if (!target) return;
    const session = getMemberSnapshot();
    const nameInput = target.querySelector('[name="name"]');
    const emailInput = target.querySelector('[name="email"]');
    const memberNote = target.querySelector('[data-feedback-member-note]');

    if (session && session.authenticated && session.member) {
      if (nameInput && (!nameInput.value.trim() || nameInput.dataset.tbAutofilled === '1')) {
        nameInput.value = session.member.name || '';
        nameInput.dataset.tbAutofilled = '1';
      }
      if (emailInput && (!emailInput.value.trim() || emailInput.dataset.tbAutofilled === '1')) {
        emailInput.value = session.member.email || '';
        emailInput.dataset.tbAutofilled = '1';
      }
      if (memberNote) {
        memberNote.textContent = 'Signed in as ' + session.member.name + '. Your contact details are pre-filled (editable).';
        memberNote.hidden = false;
      }
    } else {
      if (nameInput && nameInput.dataset.tbAutofilled === '1') {
        nameInput.value = '';
        delete nameInput.dataset.tbAutofilled;
      }
      if (emailInput && emailInput.dataset.tbAutofilled === '1') {
        emailInput.value = '';
        delete emailInput.dataset.tbAutofilled;
      }
      if (memberNote) {
        memberNote.textContent = '';
        memberNote.hidden = true;
      }
    }
  }

  function validatePayload(payload) {
    const fields = {};
    const name = String(payload.name || '').trim();
    const email = String(payload.email || '').trim().toLowerCase();
    const category = String(payload.category || '').trim();
    const message = String(payload.message || '').trim();

    if (name.length > MAX_NAME_LENGTH) {
      fields.name = 'Name must be 100 characters or fewer.';
    }
    if (email !== '' && !isValidEmail(email)) {
      fields.email = 'Please enter a valid email address.';
    }
    if (!category) {
      fields.category = 'Please choose a feedback category.';
    } else if (!CATEGORIES.includes(category)) {
      fields.category = 'Please select one of the available feedback categories.';
    }
    if (!message) {
      fields.message = 'Please enter your feedback message.';
    } else if (message.length > MAX_MESSAGE_LENGTH) {
      fields.message = 'Feedback message must be 1000 characters or fewer.';
    }

    const keys = Object.keys(fields);
    if (keys.length > 0) {
      return { valid: false, error: fields[keys[0]], fields: fields };
    }
    return {
      valid: true,
      error: '',
      fields: {},
      clean: { name: name, email: email, category: category, message: message },
    };
  }

  async function submit(payload, options) {
    const opts = options || {};
    const requestToken = opts.requestToken || generateToken();
    const body = {
      name: String(payload.name || '').trim(),
      email: String(payload.email || '').trim(),
      category: String(payload.category || '').trim(),
      message: String(payload.message || '').trim(),
      request_token: requestToken,
    };

    async function sendOnce(csrfOverride) {
      const headers = { 'Content-Type': 'application/json' };
      const csrf = csrfOverride || getCsrfToken();
      if (csrf) headers['X-CSRF-Token'] = csrf;

      const res = await fetch(ENDPOINT, {
        method: 'POST',
        headers: headers,
        credentials: 'same-origin',
        body: JSON.stringify(body),
      });
      let data = null;
      try { data = await res.json(); } catch (_) { data = null; }
      return { ok: res.ok, status: res.status, data: data };
    }

    let result = await sendOnce();
    if (result.status === 403 && result.data && result.data.code === 'CSRF_INVALID' && result.data.csrf_token) {
      result = await sendOnce(result.data.csrf_token);
    }
    return result;
  }

  function bindForm(formOrSelector) {
    const form = resolveForm(formOrSelector);
    if (!form || form.dataset.tbFeedbackBound === '1') return false;

    form.dataset.tbFeedbackBound = '1';
    boundForms.add(form);

    const statusEl = findStatusElement(form);
    const nameInput = form.querySelector('[name="name"]');
    const emailInput = form.querySelector('[name="email"]');
    const categorySelect = form.querySelector('[name="category"]');
    const messageInput = form.querySelector('[name="message"]');
    const counterEl = form.querySelector('[data-feedback-counter]');
    const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');

    populateCategories(categorySelect);
    syncMemberFields(form);

    let submitting = false;
    let activeToken = generateToken();

    function updateCounter() {
      if (!counterEl || !messageInput) return;
      const len = messageInput.value.length;
      counterEl.textContent = len + ' / ' + MAX_MESSAGE_LENGTH;
      counterEl.classList.toggle('is-over-limit', len > MAX_MESSAGE_LENGTH);
    }

    function markEdited(input) {
      if (!input) return;
      input.addEventListener('input', function () {
        delete input.dataset.tbAutofilled;
        activeToken = generateToken();
      });
    }

    markEdited(nameInput);
    markEdited(emailInput);
    if (categorySelect) {
      categorySelect.addEventListener('change', function () {
        activeToken = generateToken();
      });
    }
    if (messageInput) {
      messageInput.setAttribute('maxlength', String(MAX_MESSAGE_LENGTH));
      messageInput.addEventListener('input', function () {
        activeToken = generateToken();
        updateCounter();
      });
      updateCounter();
    }

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (submitting) return;

      clearFieldErrors(form);

      const raw = {
        name: nameInput ? nameInput.value : '',
        email: emailInput ? emailInput.value : '',
        category: categorySelect ? categorySelect.value : '',
        message: messageInput ? messageInput.value : '',
      };

      const check = validatePayload(raw);
      if (!check.valid) {
        showFieldErrors(form, check.fields);
        setStatus(statusEl, 'error', check.error);
        const firstInvalid = form.querySelector('[aria-invalid="true"]');
        if (firstInvalid && typeof firstInvalid.focus === 'function') firstInvalid.focus();
        return;
      }

      submitting = true;
      const originalBtnText = submitBtn ? (submitBtn.tagName === 'INPUT' ? submitBtn.value : submitBtn.textContent) : '';
      if (submitBtn) {
        submitBtn.disabled = true;
        if (submitBtn.tagName === 'INPUT') submitBtn.value = 'Sending…';
        else submitBtn.textContent = 'Sending…';
      }
      setStatus(statusEl, 'submitting', 'Sending your feedback…');

      try {
        const res = await submit(check.clean, { requestToken: activeToken });
        if (res.ok && res.data) {
          setStatus(statusEl, 'success', res.data.message || 'Thank you for your feedback! Our team has received your message.');
          if (categorySelect) categorySelect.value = '';
          if (messageInput) messageInput.value = '';
          updateCounter();
          activeToken = generateToken();
          syncMemberFields(form);
          window.dispatchEvent(new CustomEvent('tidebites:feedback-submitted', {
            detail: res.data,
          }));
        } else {
          const errData = res.data || {};
          if (errData.fields) showFieldErrors(form, errData.fields);
          setStatus(
            statusEl,
            'error',
            errData.error || 'Could not submit your feedback right now. Please try again.'
          );
          if (res.status === 409) {
            activeToken = generateToken();
          }
        }
      } catch (err) {
        console.error('Feedback submit failed:', err);
        setStatus(statusEl, 'error', 'Network error while sending feedback. Please try again.');
      } finally {
        submitting = false;
        if (submitBtn) {
          submitBtn.disabled = false;
          if (submitBtn.tagName === 'INPUT') submitBtn.value = originalBtnText;
          else submitBtn.textContent = originalBtnText;
        }
      }
    });

    return true;
  }

  window.addEventListener('tidebites:member-changed', function () {
    boundForms.forEach(function (form) {
      syncMemberFields(form);
    });
  });

  window.TideBitesFeedback = {
    ENDPOINT: ENDPOINT,
    CATEGORIES: CATEGORIES.slice(),
    MAX_NAME_LENGTH: MAX_NAME_LENGTH,
    MAX_MESSAGE_LENGTH: MAX_MESSAGE_LENGTH,
    bindForm: bindForm,
    syncMemberFields: syncMemberFields,
    populateCategories: populateCategories,
    validatePayload: validatePayload,
    submit: submit,
  };

  function autoBind() {
    bindForm();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', autoBind);
  } else {
    autoBind();
  }
})();
