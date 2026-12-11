'use strict';
const navToggle = document.querySelector('.nav-toggle');
if (navToggle) {
  const header = document.querySelector('.site-header');
  const nav = document.getElementById('admin-nav');
  header.classList.add('enhanced');
  navToggle.hidden = false;
  navToggle.addEventListener('click', () => {
    const expanded = navToggle.getAttribute('aria-expanded') === 'true';
    navToggle.setAttribute('aria-expanded', String(!expanded));
    nav.classList.toggle('is-open', !expanded);
  });
  header.addEventListener('keydown', event => {
    if (event.key === 'Escape' && nav.classList.contains('is-open')) {
      nav.classList.remove('is-open');
      navToggle.setAttribute('aria-expanded', 'false');
      navToggle.focus();
    }
  });
}
const imageInput = document.getElementById('image');
if (imageInput) {
  const preview = document.getElementById('image-preview');
  const label = document.getElementById('preview-label');
  const error = document.getElementById('preview-error');
  const filename = document.getElementById('file-name');
  filename.textContent = 'No image selected';
  const original = {src: preview.src, className: preview.className, label: label.textContent};
  let objectUrl;
  imageInput.addEventListener('change', () => {
    if (objectUrl) URL.revokeObjectURL(objectUrl);
    error.textContent = '';
    imageInput.setCustomValidity('');
    preview.src = original.src;
    preview.className = original.className;
    label.textContent = original.label;
    const file = imageInput.files[0];
    filename.textContent = file ? file.name : 'No image selected';
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2097152) {
      error.textContent = 'Choose a JPG, PNG or WebP image no larger than 2 MiB.';
      imageInput.setCustomValidity(error.textContent);
      return;
    }
    objectUrl = URL.createObjectURL(file);
    const probe = new Image();
    const currentUrl = objectUrl;
    probe.onload = () => {
      if (currentUrl !== objectUrl) return;
      if (probe.width > 6000 || probe.height > 6000 || probe.width * probe.height > 16000000) {
        error.textContent = 'Choose an image up to 6,000 px per side and 16 megapixels.';
        imageInput.setCustomValidity(error.textContent);
        return;
      }
      preview.src = currentUrl;
      preview.classList.remove('placeholder-image');
      label.textContent = 'New image preview';
    };
    probe.onerror = () => {
      if (currentUrl !== objectUrl) return;
      error.textContent = 'This image could not be opened. Choose another file.';
      imageInput.setCustomValidity(error.textContent);
    };
    probe.src = objectUrl;
  });
}
// A successful POST redirects; do not retain a disabled button after back navigation.
document.querySelectorAll('form[method="post"]').forEach(form => {
  form.addEventListener('submit', event => {
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
      event.preventDefault();
      return;
    }
    const submit = form.querySelector('button[type="submit"]');
    if (submit) submit.disabled = true;
  });
});
window.addEventListener('pageshow', () => {
  document.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = false; });
});

(() => {const category=document.querySelector('.food-form #category'), image=document.querySelector('.food-form #image'), settings=document.getElementById('drink-settings');if(!category||!image||!settings)return;function update(){settings.hidden=category.value!=='drinks';image.required=image.dataset.newFood==='1'&&category.value!=='drinks';}category.addEventListener('change',update);update();})();

// P42: Inline expand/collapse details for unified Orders and Feedback lists.
document.querySelectorAll('[data-expand-target]').forEach(btn => {
  btn.addEventListener('click', () => {
    const targetId = btn.getAttribute('data-expand-target');
    const panel = targetId ? document.getElementById(targetId) : null;
    if (!panel) return;
    const willOpen = panel.hidden;
    panel.hidden = !willOpen;
    btn.setAttribute('aria-expanded', String(willOpen));
    btn.classList.toggle('is-open', willOpen);
    const label = btn.querySelector('.expand-label');
    if (label) {
      label.textContent = willOpen
        ? (btn.getAttribute('data-label-open') || 'Hide')
        : (btn.getAttribute('data-label-closed') || 'Details');
    }
    const item = btn.closest('.deck-list-item');
    if (item) item.classList.toggle('is-expanded', willOpen);
  });
});

document.querySelectorAll('.deck-row').forEach(row => {
  const btn = row.querySelector('[data-expand-target]');
  if (!btn) return;
  row.classList.add('is-clickable');
  row.addEventListener('click', event => {
    if (event.target.closest('button, a, form, input, select, textarea, label')) return;
    btn.click();
  });
});

// Admin login password visibility toggle (open eye when visible, closed eye when hidden).
document.querySelectorAll('[data-admin-toggle-password]').forEach(btn => {
  btn.addEventListener('click', () => {
    const input = document.getElementById(btn.getAttribute('data-admin-toggle-password') || '');
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    btn.setAttribute('aria-pressed', String(show));
    btn.classList.toggle('is-visible', show);
  });
});

// Preserve scroll position across in-list action form submissions (status toggle, mark read, confirm pickup).
(() => {
  const KEY = 'tb_admin_scroll';
  try {
    const raw = sessionStorage.getItem(KEY);
    if (raw) {
      sessionStorage.removeItem(KEY);
      const saved = JSON.parse(raw);
      if (saved && saved.path === location.pathname && typeof saved.y === 'number' && Date.now() - saved.ts < 15000) {
        if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
        const restore = () => window.scrollTo({ top: saved.y, left: 0, behavior: 'instant' });
        restore();
        requestAnimationFrame(restore);
        window.addEventListener('load', () => {
          restore();
          setTimeout(() => {
            restore();
            if ('scrollRestoration' in history) history.scrollRestoration = 'auto';
          }, 50);
        }, { once: true });
      }
    }
  } catch {}

  document.querySelectorAll('.status-switch-form, .feedback-toggle-form, .order-complete-form').forEach(form => {
    form.addEventListener('submit', event => {
      if (event.defaultPrevented) return;
      try {
        sessionStorage.setItem(KEY, JSON.stringify({
          path: location.pathname,
          y: window.scrollY,
          ts: Date.now()
        }));
      } catch {}
    });
  });
})();

// Floating bottom flash toast: auto-dismiss after a few seconds (pauses on hover, supports manual close).
document.querySelectorAll('.admin-toast').forEach(toast => {
  const duration = Number(toast.getAttribute('data-auto-dismiss')) || 3600;
  let timer = null;
  const dismiss = () => {
    if (toast.classList.contains('is-leaving')) return;
    toast.classList.add('is-leaving');
    setTimeout(() => toast.remove(), 280);
  };
  const startTimer = () => {
    clearTimeout(timer);
    timer = setTimeout(dismiss, duration);
  };
  const closeBtn = toast.querySelector('.admin-toast-close');
  if (closeBtn) closeBtn.addEventListener('click', dismiss);
  toast.addEventListener('mouseenter', () => clearTimeout(timer));
  toast.addEventListener('mouseleave', startTimer);
  startTimer();
});

// Floating Back to Top button for Admin Control Deck.
(() => {
  const btn = document.getElementById('admin-back-to-top');
  if (!btn) return;
  const THRESHOLD = 260;
  const sync = () => {
    const y = window.scrollY || document.documentElement.scrollTop || 0;
    btn.hidden = y <= THRESHOLD;
  };
  btn.addEventListener('click', () => {
    const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: 0, behavior: reduced ? 'instant' : 'smooth' });
  });
  window.addEventListener('scroll', sync, { passive: true });
  window.addEventListener('load', sync);
  sync();
})();

// Helper to show a minimalist floating bottom toast (auto-dismisses after 3.6s).
function showAdminToast(message, duration = 3600) {
  document.querySelectorAll('.admin-toast').forEach(el => el.remove());
  const toast = document.createElement('div');
  toast.className = 'notice admin-toast';
  toast.setAttribute('role', 'status');
  toast.setAttribute('aria-live', 'polite');
  toast.textContent = message;
  document.body.appendChild(toast);
  let timer = null;
  const dismiss = () => {
    if (toast.classList.contains('is-leaving')) return;
    toast.classList.add('is-leaving');
    setTimeout(() => toast.remove(), 280);
  };
  const start = () => {
    clearTimeout(timer);
    timer = setTimeout(dismiss, duration);
  };
  toast.addEventListener('mouseenter', () => clearTimeout(timer));
  toast.addEventListener('mouseleave', start);
  start();
}

// Drag-and-drop (+ Alt+Arrow keyboard) reordering for Food Management list.
(() => {
  const list = document.querySelector('.food-list[data-reorder-url]');
  if (!list) return;
  const url = list.getAttribute('data-reorder-url');
  const csrf = list.getAttribute('data-reorder-csrf');
  if (!url || !csrf) return;

  let draggingRow = null;
  let beforeOrder = [];
  let saving = false;

  const getRows = () => Array.from(list.querySelectorAll('.food-row[data-food-id]'));
  const clearDropMarks = () => {
    getRows().forEach(r => r.classList.remove('is-drag-over-above', 'is-drag-over-below'));
  };

  async function persistOrder(previousRows) {
    const rows = getRows();
    const ids = rows.map(r => r.getAttribute('data-food-id') || '').filter(Boolean);
    const prevIds = previousRows.map(r => r.getAttribute('data-food-id') || '');
    if (ids.length < 2 || ids.join(',') === prevIds.join(',')) return;
    if (saving) return;
    saving = true;

    const formData = new FormData();
    formData.append('csrf', csrf);
    ids.forEach(id => formData.append('ids[]', id));

    try {
      const resp = await fetch(url, {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body: formData,
        credentials: 'same-origin'
      });
      const data = await resp.json().catch(() => null);
      if (!resp.ok || !data || !data.ok) {
        throw new Error((data && data.error) || 'Unable to save menu order.');
      }
      if (data.orders && typeof data.orders === 'object') {
        rows.forEach(row => {
          const id = row.getAttribute('data-food-id');
          const numEl = row.querySelector('.food-order-num');
          if (id && numEl && Object.prototype.hasOwnProperty.call(data.orders, id)) {
            numEl.textContent = String(data.orders[id]);
          }
        });
      }
      showAdminToast('Menu order updated.');
    } catch (err) {
      previousRows.forEach(r => list.appendChild(r));
      showAdminToast(err && err.message ? err.message : 'Unable to save menu order.');
    } finally {
      saving = false;
    }
  }

  list.addEventListener('dragstart', event => {
    const row = event.target.closest('.food-row[data-food-id]');
    if (!row || saving) {
      event.preventDefault();
      return;
    }
    if (event.target.closest('a, input, select, textarea, .status-switch')) {
      event.preventDefault();
      return;
    }
    draggingRow = row;
    beforeOrder = getRows();
    row.classList.add('is-dragging');
    if (event.dataTransfer) {
      event.dataTransfer.effectAllowed = 'move';
      event.dataTransfer.setData('text/plain', row.getAttribute('data-food-id') || '');
    }
  });

  list.addEventListener('dragover', event => {
    if (!draggingRow) return;
    const target = event.target.closest('.food-row[data-food-id]');
    if (!target || target === draggingRow) return;
    event.preventDefault();
    if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
    clearDropMarks();
    const rect = target.getBoundingClientRect();
    const after = event.clientY > rect.top + rect.height / 2;
    target.classList.add(after ? 'is-drag-over-below' : 'is-drag-over-above');
  });

  list.addEventListener('dragleave', event => {
    const row = event.target.closest('.food-row[data-food-id]');
    if (row && !row.contains(event.relatedTarget)) {
      row.classList.remove('is-drag-over-above', 'is-drag-over-below');
    }
  });

  list.addEventListener('drop', event => {
    if (!draggingRow) return;
    const target = event.target.closest('.food-row[data-food-id]');
    event.preventDefault();
    clearDropMarks();
    if (target && target !== draggingRow) {
      const rect = target.getBoundingClientRect();
      const after = event.clientY > rect.top + rect.height / 2;
      if (after) target.after(draggingRow);
      else target.before(draggingRow);
      persistOrder(beforeOrder);
    }
  });

  list.addEventListener('dragend', () => {
    clearDropMarks();
    if (draggingRow) draggingRow.classList.remove('is-dragging');
    draggingRow = null;
  });

  // Keyboard support: focus drag handle and press Alt+ArrowUp / Alt+ArrowDown to move item.
  list.addEventListener('keydown', event => {
    if (!event.altKey || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;
    const handle = event.target.closest('.drag-handle');
    const row = handle ? handle.closest('.food-row[data-food-id]') : null;
    if (!row || saving) return;
    event.preventDefault();
    const prev = getRows();
    if (event.key === 'ArrowUp' && row.previousElementSibling) {
      row.previousElementSibling.before(row);
      handle.focus();
      persistOrder(prev);
    } else if (event.key === 'ArrowDown' && row.nextElementSibling) {
      row.nextElementSibling.after(row);
      handle.focus();
      persistOrder(prev);
    }
  });
})();
