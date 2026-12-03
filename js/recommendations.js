/* ===== TideBites Today's Recommendations (B-4) =====
   Loads daily active meals/desserts from api/foods/recommendations.php (Asia/Taipei calendar day),
   powers the existing #favorites-grid carousel without duplicating homepage sections, and
   provides a shared interface for A's future #todays-recommendations / #recommendation-grid. */
(function () {
  const ENDPOINT = 'api/foods/recommendations.php';

  const state = {
    loaded: false,
    loading: false,
    date: null,
    timezone: 'Asia/Taipei',
    items: [],
    timers: new WeakMap(),
  };

  function escHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function formatPrice(value) {
    if (window.TideBitesMenu && typeof window.TideBitesMenu.formatPrice === 'function') {
      return window.TideBitesMenu.formatPrice(value);
    }
    return 'NT$' + Math.round(Number(value) || 0).toLocaleString('en-US');
  }

  function summarize(text) {
    if (window.TideBitesMenu && typeof window.TideBitesMenu.shortDescription === 'function') {
      return window.TideBitesMenu.shortDescription(text);
    }
    const clean = String(text || '').trim();
    const words = clean.split(/\s+/);
    return words.length > 15 ? words.slice(0, 15).join(' ') + '…' : clean;
  }

  function openDishById(id) {
    const key = String(id);
    if (window.TideBitesMenu && typeof window.TideBitesMenu.openDish === 'function') {
      window.TideBitesMenu.openDish(key);
      return true;
    }
    const menuCard = document.querySelector('#menu-grid article[data-id="' + CSS.escape(key) + '"]');
    if (menuCard) {
      menuCard.click();
      return true;
    }
    return false;
  }

  function clearTimer(container) {
    const timer = state.timers.get(container);
    if (timer) {
      clearInterval(timer);
      state.timers.delete(container);
    }
  }

  function findPrimaryContainer() {
    return (
      document.getElementById('recommendation-grid') ||
      document.querySelector('[data-recommendations-container]') ||
      document.getElementById('favorites-grid')
    );
  }

  function renderCarousel(target, items) {
    clearTimer(target);
    target.replaceChildren();

    if (!items.length) {
      target.textContent = 'No recommendations are currently available.';
      return;
    }

    const carousel = document.createElement('div');
    carousel.className = 'favorites-carousel';

    const viewport = document.createElement('div');
    viewport.className = 'favorites-viewport';

    const track = document.createElement('div');
    track.className = 'favorites-track';

    const dots = document.createElement('div');
    dots.className = 'favorites-dots';
    dots.setAttribute('aria-label', "Today's recommendations slider");

    items.forEach(function (dish, index) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'favorite-slide';
      button.dataset.dishId = String(dish.id);
      button.dataset.recommendationId = String(dish.id);
      button.setAttribute('aria-label', 'View ' + dish.name);

      const promoHtml = dish.promo_tag
        ? '<span class="tb-promo-badge-wrap"><span class="tb-promo-badge"><i class="fa fa-star" aria-hidden="true"></i> ' + escHtml(dish.promo_tag) + '</span></span>'
        : '';

      button.innerHTML =
        '<span class="favorite-slide-media">' +
          '<img loading="lazy" src="' + escHtml(dish.image_path) + '" alt="' + escHtml(dish.image_alt) + '">' +
        '</span>' +
        '<span class="favorite-slide-copy">' +
          '<span class="favorite-label">' + escHtml(dish.badge_label || "TODAY'S PICK") + '</span>' +
          promoHtml +
          '<span class="favorite-name">' + escHtml(dish.name) + '</span>' +
          '<span class="favorite-desc">' + escHtml(summarize(dish.description)) + '</span>' +
          '<span class="favorite-price">' + escHtml(formatPrice(dish.price)) + '</span>' +
          '<span class="favorite-link">View Dish <i class="fa fa-arrow-right" aria-hidden="true"></i></span>' +
        '</span>';

      button.addEventListener('click', function () {
        openDishById(dish.id);
      });

      track.appendChild(button);

      const dot = document.createElement('button');
      dot.type = 'button';
      dot.className = 'favorite-dot';
      dot.setAttribute('aria-label', 'Go to recommendation ' + (index + 1));
      dot.addEventListener('click', function () {
        goTo(index, true);
      });
      dots.appendChild(dot);
    });

    viewport.appendChild(track);
    carousel.appendChild(viewport);
    if (items.length > 1) {
      carousel.appendChild(dots);
    }
    target.appendChild(carousel);

    const dotButtons = Array.from(dots.querySelectorAll('.favorite-dot'));
    let current = 0;

    function goTo(index, restartAuto) {
      current = (index + items.length) % items.length;
      track.style.transform = 'translateX(-' + (current * 100) + '%)';
      dotButtons.forEach(function (dot, i) {
        dot.classList.toggle('is-active', i === current);
        if (i === current) dot.setAttribute('aria-current', 'true');
        else dot.removeAttribute('aria-current');
      });
      if (restartAuto) startAuto();
    }

    function stopAuto() {
      clearTimer(target);
    }

    function startAuto() {
      stopAuto();
      if (items.length <= 1) return;
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      const timer = setInterval(function () {
        if (!document.hidden) goTo(current + 1, false);
      }, 7000);
      state.timers.set(target, timer);
    }

    carousel.addEventListener('mouseenter', stopAuto);
    carousel.addEventListener('mouseleave', startAuto);
    carousel.addEventListener('focusin', stopAuto);
    carousel.addEventListener('focusout', startAuto);

    goTo(0, false);
    startAuto();
  }

  function renderCards(target, items) {
    clearTimer(target);
    target.replaceChildren();

    if (!items.length) {
      const empty = document.createElement('p');
      empty.className = 'tb-muted';
      empty.textContent = 'No recommendations are currently available.';
      target.appendChild(empty);
      return;
    }

    items.forEach(function (dish) {
      const card = document.createElement('article');
      card.className = 'tb-recommendation-card';
      card.dataset.dishId = String(dish.id);
      card.dataset.recommendationId = String(dish.id);
      card.dataset.category = dish.category;
      card.tabIndex = 0;
      card.setAttribute('role', 'button');
      card.setAttribute('aria-label', 'View ' + dish.name);

      const categoryLabel = dish.category === 'meals' ? 'Meals' : 'Desserts';
      const promoHtml = dish.promo_tag
        ? '<p class="tb-promo-badge-wrap"><span class="tb-promo-badge"><i class="fa fa-star" aria-hidden="true"></i> ' + escHtml(dish.promo_tag) + '</span></p>'
        : '';

      card.innerHTML =
        '<div class="tb-recommendation-media">' +
          '<img loading="lazy" src="' + escHtml(dish.image_path) + '" alt="' + escHtml(dish.image_alt) + '">' +
        '</div>' +
        '<div class="tb-recommendation-body">' +
          '<p class="tb-recommendation-label">' + escHtml(dish.badge_label || "TODAY'S PICK") + '</p>' +
          promoHtml +
          '<h3 class="tb-recommendation-title">' + escHtml(dish.name) + '</h3>' +
          '<p class="tb-recommendation-meta">' + categoryLabel + ' · ' + escHtml(formatPrice(dish.price)) + '</p>' +
          '<p class="tb-recommendation-desc">' + escHtml(summarize(dish.description)) + '</p>' +
          '<span class="tb-recommendation-cta">View Dish <i class="fa fa-arrow-right" aria-hidden="true"></i></span>' +
        '</div>';

      card.addEventListener('click', function () {
        openDishById(dish.id);
      });
      card.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          openDishById(dish.id);
        }
      });

      target.appendChild(card);
    });
  }

  function renderInto(container, options) {
    const target = typeof container === 'string' ? document.querySelector(container) : container;
    if (!target) return false;
    const explicitLayout = (options && options.layout) || target.dataset.recommendationsLayout;
    const layout = explicitLayout || (target.id === 'favorites-grid' ? 'carousel' : 'cards');
    const items = (options && Array.isArray(options.items)) ? options.items : state.items;

    target.dataset.recommendationsDate = state.date || '';
    target.dataset.recommendationsCount = String(items.length);

    if (layout === 'carousel') {
      renderCarousel(target, items);
    } else {
      renderCards(target, items);
    }

    if (typeof window.updateSidebarActive === 'function') {
      window.updateSidebarActive();
    }
    return true;
  }

  function syncDateLabels() {
    if (!state.date) return;
    document.querySelectorAll('[data-recommendations-date]').forEach(function (el) {
      el.textContent = state.date;
    });
  }

  async function load(options) {
    if (window.TideBitesMenuUnavailable) return null;
    if (state.loading) return null;
    state.loading = true;
    const target = (options && options.target) || findPrimaryContainer();

    try {
      const res = await fetch(ENDPOINT, { cache: 'no-store' });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      if (!data || !Array.isArray(data.items)) throw new Error('Invalid recommendations response');

      state.date = typeof data.date === 'string' ? data.date : null;
      state.timezone = typeof data.timezone === 'string' ? data.timezone : 'Asia/Taipei';
      state.items = data.items;
      state.loaded = true;

      syncDateLabels();
      if (target) {
        renderInto(target);
      }

      window.dispatchEvent(new CustomEvent('tidebites:recommendations-loaded', {
        detail: {
          date: state.date,
          timezone: state.timezone,
          items: state.items.map(function (it) { return { ...it }; }),
        },
      }));
      return data;
    } catch (err) {
      console.error('Recommendations API failed:', err);
      if (target) {
        clearTimer(target);
        target.textContent = 'Recommendations are unavailable right now.';
      }
      return null;
    } finally {
      state.loading = false;
    }
  }

  window.TideBitesRecommendations = {
    ENDPOINT: ENDPOINT,
    load: load,
    refresh: function () { return load(); },
    getItems: function () { return state.items.map(function (it) { return { ...it }; }); },
    getDate: function () { return state.date; },
    renderInto: renderInto,
  };

  // Load automatically once menu is ready (or immediately if menu already initialized).
  window.addEventListener('tidebites:menu-ready', function () {
    load();
  });
  if (window.TideBitesMenu) {
    load();
  }
})();
