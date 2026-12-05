const sidebar = document.getElementById("mySidebar");
const overlay = document.getElementById("myOverlay");

function w3_open() {
  sidebar.classList.add("is-open");
  if (window.innerWidth <= 992) {
    sidebar.style.display = "flex";
    overlay.style.display = "block";
  }
}

function w3_close() {
  // 只在小螢幕 (≤992px) 才收起 sidebar，桌面版保持 w3.css 的 display:block!important
  if (window.innerWidth <= 992) {
    sidebar.classList.remove("is-open");
    sidebar.style.display = "none";
  }
  overlay.style.display = "none";
}

// Ensure the mobile menu starts closed, including after browser history restoration.
if (window.innerWidth <= 992) w3_close();
window.addEventListener("pageshow", () => { if (window.innerWidth <= 992) w3_close(); });
window.addEventListener("resize", () => {
  if (window.innerWidth > 992) {
    sidebar.classList.remove("is-open");
    sidebar.style.removeProperty("display");
    overlay.style.display = "none";
  } else if (!sidebar.classList.contains("is-open")) {
    w3_close();
  }
});

// ========== Sidebar Scroll Spy ==========

const sidebarLinks = document.querySelectorAll(
    '#mySidebar .w3-bar-block a'
);

function setSidebarActiveById(sectionId) {
    sidebarLinks.forEach(function (link) {
        const isActive = link.getAttribute('href') === '#' + sectionId;
        link.classList.toggle('active', isActive);
        if (isActive) {
            link.setAttribute('aria-current', 'location');
        } else {
            link.removeAttribute('aria-current');
        }
    });
}

function updateSidebarActive() {
    let currentSection = 'portfolio';
    const nearBottom = (window.innerHeight + window.scrollY) >= (document.documentElement.scrollHeight - 24);

    if (nearBottom && sidebarLinks.length) {
        const lastHref = sidebarLinks[sidebarLinks.length - 1].getAttribute('href');
        if (lastHref && lastHref.startsWith('#')) {
            currentSection = lastHref.slice(1);
        }
    } else {
        sidebarLinks.forEach(function (link) {
            const href = link.getAttribute('href');
            const section = href ? document.querySelector(href) : null;
            if (section && section.getBoundingClientRect().top <= 150) {
                currentSection = section.id;
            }
        });
    }

    setSidebarActiveById(currentSection);
}

sidebarLinks.forEach(function (link) {
    link.addEventListener('click', function () {
        const href = link.getAttribute('href');
        if (href && href.startsWith('#')) {
            setSidebarActiveById(href.slice(1));
        }
    });
});

window.addEventListener('scroll', updateSidebarActive, {
    passive: true,
});

window.addEventListener('resize', updateSidebarActive);
window.addEventListener('load', updateSidebarActive);

updateSidebarActive();

// ========== Back to Top Button (B-4) ==========
(function () {
  const backToTopBtn = document.getElementById('back-to-top');
  if (!backToTopBtn) return;

  const SHOW_THRESHOLD = 300;
  function syncBackToTopVisibility() {
    const y = window.scrollY || document.documentElement.scrollTop || 0;
    backToTopBtn.hidden = y <= SHOW_THRESHOLD;
  }

  backToTopBtn.addEventListener('click', function () {
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({
      top: 0,
      behavior: prefersReduced ? 'instant' : 'smooth',
    });
  });

  window.addEventListener('scroll', syncBackToTopVisibility, { passive: true });
  window.addEventListener('load', syncBackToTopVisibility);
  syncBackToTopVisibility();
})();

// ========== FAQ 卡片點擊展開 ========= 
document.querySelectorAll('.faq-card').forEach(function (card) {
  const trigger = card.querySelector('.faq-question');
  if (!trigger) return;
  function toggleFaq() {
    const isOpen = card.classList.toggle('open');
    trigger.setAttribute('aria-expanded', String(isOpen));
  }
  trigger.addEventListener('click', toggleFaq);
  trigger.addEventListener('keydown', function (event) {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      toggleFaq();
    }
  });
});

// ========== Menu Filtering + Pagination + Shopping Cart ==========
(async function () {
  const ITEMS_PER_PAGE = 6;
  const grid = document.getElementById('menu-grid');
  const bar = document.getElementById('pagination-bar');
  const filterButtons = document.querySelectorAll('.filter-button');
  const dialogs = ['dish-dialog', 'cart-dialog', 'review-dialog', 'complete-dialog'];
  const dishDialog = document.getElementById('dish-dialog');
  const cartDialog = document.getElementById('cart-dialog');
  const reviewDialog = document.getElementById('review-dialog');
  const completeDialog = document.getElementById('complete-dialog');
  const quantityInput = document.getElementById('dish-quantity');
  const cartBadge = document.getElementById('cart-badge');
  const storageKey = 'tidebites_demo_cart_v1';
  if (!grid || !bar || !dishDialog || !cartDialog || !reviewDialog) return;

  // ── Safe HTML escaping for dynamic rendering ──
  function escHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }


  // ── Pickup locations, dates, and times come from the server (single source: config/order-options.php) ──
  // Dates & times are computed on the server in Asia/Taipei, so the customer's device clock does not matter.
  const pickupSelect = document.getElementById('pickup-location');
  const pickupDateSelect = document.getElementById('pickup-date');
  const pickupDateHint = document.getElementById('pickup-date-hint');
  const pickupTimeSelect = document.getElementById('pickup-time');
  let pickupStatus = 'loading'; // 'loading' | 'ready' | 'failed'
  let pickupSchedule = null;    // { accepting, is_member, today_date, max_advance_days, dates: [...], today_message, message }

  function findDateEntry(dateStr) {
    if (!pickupSchedule || !Array.isArray(pickupSchedule.dates)) return null;
    return pickupSchedule.dates.find(function (d) { return d.date === dateStr; }) || null;
  }

  function selectedPickupDateEntry() {
    if (!pickupDateSelect) return null;
    return findDateEntry(pickupDateSelect.value);
  }

  function pickupTimeLabel(value) {
    // value: "YYYY-MM-DD HH:MM" (Asia/Taipei)
    if (!value) return '';
    const parts = String(value).trim().split(/\s+/);
    if (parts.length < 2) return String(value);
    const datePart = parts[0];
    const timePart = parts[1];
    const entry = findDateEntry(datePart);
    if (entry && entry.short_label) {
      return entry.short_label + ' ' + timePart;
    }
    if (pickupSchedule && pickupSchedule.today_date === datePart) {
      return 'Today · ' + datePart + ' ' + timePart;
    }
    return datePart + ' ' + timePart;
  }

  function updatePickupWarning() {
    const warning = document.getElementById('pickup-time-warning');
    const review = document.getElementById('review-order');
    const dates = (pickupSchedule && Array.isArray(pickupSchedule.dates)) ? pickupSchedule.dates : [];
    const selectedEntry = selectedPickupDateEntry();
    const available = pickupStatus === 'ready' && pickupSchedule && pickupSchedule.accepting &&
      selectedEntry && Array.isArray(selectedEntry.slots) && selectedEntry.slots.length > 0;

    let message = '';
    if (pickupStatus === 'failed') {
      message = 'Pickup dates and times are unavailable. Go back and try again.';
    } else if (pickupStatus === 'ready' && pickupSchedule) {
      if (!pickupSchedule.accepting || dates.length === 0) {
        message = pickupSchedule.message || 'No pickup times are currently available.';
      } else if (!pickupSchedule.today_available && pickupSchedule.message) {
        message = pickupSchedule.message;
      }
    }

    if (pickupDateHint) {
      if (pickupStatus === 'ready' && pickupSchedule) {
        if (!pickupSchedule.is_member) {
          pickupDateHint.textContent = 'Guests can book same-day pickup only. Sign in or join TideBites Rewards to preorder up to 7 days in advance.';
        } else if (selectedEntry && selectedEntry.is_preorder) {
          pickupDateHint.textContent = 'Advance preorder (Asia/Taipei) · Free cancellation up to 24 hours before pickup. Points are credited once pickup is confirmed.';
        } else {
          pickupDateHint.textContent = 'Members can book today or preorder up to 7 days in advance (Asia/Taipei).';
        }
      } else {
        pickupDateHint.textContent = '';
      }
    }

    warning.querySelector('span').textContent = message;
    warning.hidden = !message;
    if (pickupDateSelect) {
      pickupDateSelect.disabled = (pickupStatus !== 'ready' || !pickupSchedule || !pickupSchedule.is_member || dates.length === 0);
    }
    pickupTimeSelect.disabled = !available;
    review.disabled = !available;
  }

  function renderSlotsForSelectedDate(preservePreviousTime) {
    const previous = preservePreviousTime ? pickupTimeSelect.value : '';
    const entry = selectedPickupDateEntry();
    if (!entry || !Array.isArray(entry.slots) || entry.slots.length === 0) {
      pickupTimeSelect.replaceChildren(new Option((pickupSchedule && pickupSchedule.message) || 'No pickup times available', ''));
      pickupTimeSelect.value = '';
      updatePickupWarning();
      return;
    }
    const options = entry.slots.map(function (slot) {
      const value = entry.date + ' ' + slot;
      return new Option(slot + ' (' + entry.short_label + ')', value);
    });
    pickupTimeSelect.replaceChildren(new Option('Choose a pickup time', ''), ...options);
    if (previous && options.some(function (o) { return o.value === previous; })) {
      pickupTimeSelect.value = previous;
    } else {
      pickupTimeSelect.value = '';
    }
    updatePickupWarning();
  }

  function renderPickupTimes(schedule) {
    pickupSchedule = schedule;
    const dates = (schedule && Array.isArray(schedule.dates)) ? schedule.dates : [];
    const prevDate = pickupDateSelect ? pickupDateSelect.value : '';

    if (pickupDateSelect) {
      if (!schedule || !schedule.is_member) {
        const todayStr = (schedule && schedule.today_date) ? schedule.today_date : '';
        const todayLabel = todayStr ? ('Today · ' + todayStr + ' (Same-day only)') : 'Today (Same-day only)';
        pickupDateSelect.replaceChildren(new Option(todayLabel, todayStr));
        pickupDateSelect.value = todayStr;
      } else if (dates.length === 0) {
        pickupDateSelect.replaceChildren(new Option('No pickup dates available', ''));
        pickupDateSelect.value = '';
      } else {
        const dateOptions = dates.map(function (d) { return new Option(d.label, d.date); });
        pickupDateSelect.replaceChildren(...dateOptions);
        if (prevDate && dates.some(function (d) { return d.date === prevDate; })) {
          pickupDateSelect.value = prevDate;
        } else {
          pickupDateSelect.value = dates[0].date;
        }
      }
    }

    renderSlotsForSelectedDate(true);
  }

  if (pickupDateSelect) {
    pickupDateSelect.addEventListener('change', function () {
      pendingRequestToken = null;
      // Clear any previous time selection when switching dates so an invalid slot can never remain selected.
      renderSlotsForSelectedDate(false);
    });
  }

  let optionsRequest = 0;
  async function loadOrderOptions() {
    const request = ++optionsRequest;
    pickupStatus = 'loading';
    updatePickupWarning();
    try {
      const res = await fetch('api/orders/options.php', { credentials: 'same-origin' });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      if (request !== optionsRequest) return;
      const list = data && Array.isArray(data.pickup_locations)
        ? data.pickup_locations.filter(function (v) { return typeof v === 'string' && v !== ''; })
        : [];
      if (list.length === 0 || !data.pickup_schedule) throw new Error('Invalid order options');
      const previous = pickupSelect.value;
      pickupSelect.replaceChildren(
        new Option('Choose a campus pickup location', ''),
        ...list.map(function (v) { return new Option(v, v); })
      );
      if (list.includes(previous)) pickupSelect.value = previous;
      pickupStatus = 'ready';
      renderPickupTimes(data.pickup_schedule);
    } catch (err) {
      if (request !== optionsRequest) return;
      console.error('Order options API failed:', err);
      if (pickupStatus !== 'ready') {
        pickupSelect.replaceChildren(new Option('Pickup locations unavailable — please reload the page', ''));
        if (pickupDateSelect) pickupDateSelect.replaceChildren(new Option('Pickup dates unavailable', ''));
        pickupTimeSelect.replaceChildren(new Option('Pickup times unavailable — please reload the page', ''));
        pickupStatus = 'failed';
        updatePickupWarning();
      }
    }
  }
  loadOrderOptions();

  let menu = [];
  try {
    const res = await fetch('api/foods/list.php');
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const data = await res.json();
    if (!Array.isArray(data)) throw new Error('Invalid response');
    menu = data;
  } catch (err) {
    console.error('Menu API failed:', err);
    showMenuUnavailable();
    return;
  }

  // Menu could not load: explain it, offer a retry, and keep the cart button responsive.
  function showMenuUnavailable() {
    window.TideBitesMenuUnavailable = true;
    const box = document.createElement('div');
    box.className = 'tb-muted';
    box.style.cssText = 'grid-column:1/-1;padding:2rem;text-align:center';
    const message = document.createElement('p');
    message.textContent = 'Unable to load the menu right now. Ordering is paused until the menu is available.';
    const retry = document.createElement('button');
    retry.type = 'button';
    retry.className = 'w3-button w3-black';
    retry.textContent = 'Try Again';
    retry.addEventListener('click', function () { window.location.reload(); });
    box.append(message, retry);
    grid.replaceChildren(box);
    const favGrid = document.getElementById('favorites-grid');
    if (favGrid) favGrid.textContent = 'Recommendations are unavailable right now.';
    const recGrid = document.getElementById('recommendation-grid');
    if (recGrid) recGrid.textContent = 'Recommendations are unavailable right now.';
    bar.parentElement.style.display = 'none';
    document.getElementById('open-cart').addEventListener('click', function () {
      if (window.innerWidth <= 992) w3_close();
      notify('The menu is unavailable right now, so ordering is paused. Please try again later.');
    });
  }

  // Remove the loading placeholder once menu data is ready.
  const loadingEl = document.getElementById('menu-loading');
  if (loadingEl) loadingEl.remove();

  // Card-only summaries: preserve the full live description in the detail dialog.
  const shortDescriptions = new Map(Object.entries({
  "Savory minced pork with fragrant basil and vegetables, served over fluffy rice and topped with two sunny-side-up eggs. A hearty pick for a busy day.": "Basil minced pork and vegetables with rice and two fried eggs.",
  "A comforting rice bowl with tender chicken, egg, and sweet onions, finished with a sprinkle of green onions and sesame.": "Tender chicken, egg and sweet onions over rice.",
  "Springy fish balls, sliced chicken, noodles, and fresh greens in a light, savory broth. A warm bowl of comfort between classes.": "Fish balls, sliced chicken and greens in a light noodle broth.",
  "A golden roasted chicken leg served with steamed rice, vegetables, and tasty sides. Everything you need in one satisfying plate.": "Roasted chicken leg with rice, vegetables and sides.",
  "Thick udon noodles in a tangy tomato broth with sliced meat, egg, and green onions. Bright, savory, and wonderfully comforting.": "Udon with sliced meat, egg and green onions in tomato broth.",
  "Juicy beef slices and a sunny-side-up egg over a bowl of noodles. A filling favorite when you need an energy boost.": "Beef slices and a sunny-side-up egg over noodles.",
  "A colorful bowl of chilled noodles with sliced pork, edamame, cucumber, lotus root, and sweet corn, finished with a savory sauce.": "Chilled noodles with pork, edamame, cucumber, lotus root and corn.",
  "Light, fluffy shaved milk ice topped with juicy watermelon cubes. A refreshing little escape on a sunny afternoon.": "Fluffy shaved milk ice topped with juicy watermelon.",
  "Delicate ribbons of shaved milk ice piled high with sweet mango pieces and a fruity drizzle. Bright, tropical, and irresistible.": "Shaved milk ice with sweet mango and fruity drizzle.",
  "Soft and chewy glutinous tang yuan topped with crushed peanut powder and served in a sweet sauce. A cozy Taiwanese dessert.": "Chewy tang yuan with peanut powder and sweet sauce.",
  "Fluffy Japanese-style omelet folded over seasoned fried rice and generously smothered in rich, savory curry sauce. A satisfying classic that hits the spot.": "Japanese omelet over seasoned fried rice with savory curry.",
  "Al dente spaghetti tossed in a bright, slow-simmered tomato and herb sauce, finished with a sprinkle of grated cheese. Light, tangy, and always comforting.": "Spaghetti with slow-simmered tomato herb sauce and grated cheese.",
  "Braised minced pork over steamed rice, paired with a bowl of fresh, delicate fish soup and blanched seasonal greens. An authentic taste of home-style Taiwanese comfort.": "Braised pork rice with fish soup and seasonal greens.",
  "Silky-smooth baked egg pudding infused with vanilla and crowned with a bittersweet golden caramel glaze. Melt-in-your-mouth sweetness in every spoonful.": "Vanilla egg custard with golden caramel glaze.",
  "Finely shaved ice topped with chewy brown sugar tapioca pearls and a drizzle of sweet condensed milk. The ultimate cool-down treat on a warm day.": "Shaved ice with brown sugar tapioca and condensed milk.",
  "Airy, cloud-like Japanese soufflé pancakes layered with lightly sweetened whipped cream and vibrant seasonal fruits. Soft, jiggly, and picture-perfect.": "Fluffy soufflé pancakes with whipped cream and seasonal fruits.",
  "Moist, decadent dark chocolate sponge layered with velvety chocolate ganache. Deeply cocoa-rich for true chocolate lovers.": "Dark chocolate sponge layered with chocolate ganache.",
  "Spicy, tangy fermented kimchi simmered with silky soft tofu, sliced pork, and vegetables in a bubbling broth, served with steamed rice. Bold and warming.": "Spicy kimchi stew with soft tofu, pork, vegetables and rice.",
  "Chewy, thick udon noodles and tender pork slices in a clear, savory dashi broth, topped with crisp green onions and fish cake. Simple, warm, and deeply soothing.": "Thick udon and pork in dashi broth with green onions and fish cake.",
  "Al dente spaghetti loaded with plump shrimp, squid rings, and clams in a savory garlic-white wine tomato sauce. Fresh coastal flavors in every bite.": "Spaghetti with shrimp, squid and clams in garlic-white wine tomato sauce."
}));
  function shortDescription(description) {
    const text = String(description || '').trim();
    if (shortDescriptions.has(text)) return shortDescriptions.get(text);
    const words = text.split(/\s+/);
    return words.length > 15 ? words.slice(0, 15).join(' ') + '…' : text;
  }

  // ── Render article cards into #menu-grid (drinks after non-drinks before pagination, preserving relative order) ──
  const orderedMenu = menu
    .filter(function (item) { return item.category !== 'drinks'; })
    .concat(menu.filter(function (item) { return item.category === 'drinks'; }));
  grid.replaceChildren();
  orderedMenu.forEach(function (item) {
    const article = document.createElement('article');
    article.dataset.id = String(item.id);
    article.dataset.category = item.category;
    article.tabIndex = 0;
    article.setAttribute('role', 'button');
    article.setAttribute('aria-label', 'View dish details');
    const categoryLabel = item.category === 'meals' ? 'Meals' : (item.category === 'drinks' ? 'Drinks' : 'Desserts');
    const promoHtml = item.promo_tag
      ? '<p class="tb-promo-badge-wrap"><span class="tb-promo-badge"><i class="fa fa-star" aria-hidden="true"></i> ' + escHtml(item.promo_tag) + '</span></p>'
      : '';
    article.innerHTML =
      '<img src="' + escHtml(item.image_path) + '" alt="' + escHtml(item.image_alt) + '" class="menu-dish-image" style="width:100%">' +
      '<div class="w3-container w3-white">' +
      promoHtml +
      '<p class="card-title">' + escHtml(item.name) + '</p>' +
      '<p class="card-meta">' + categoryLabel + ' · NT$' + Math.round(item.price) + '</p>' +
      '<p class="card-desc">' + escHtml(shortDescription(item.description)) + '</p>' +
      '</div>';
    grid.appendChild(article);
  });

  if (menu.length === 0) {
    const message = document.createElement('p');
    message.textContent = 'No dishes are currently available.';
    grid.appendChild(message);
  }

  const articles = Array.from(grid.querySelectorAll('article'));

  // byId uses String keys to match localStorage (which also stores string keys).
  const byId = new Map(menu.map(function (item) {
    return [String(item.id), {
      id: String(item.id), name: item.name, category: item.category,
      price: item.price, description: item.description,
      image: item.image_path, alt: item.image_alt,
      promoTag: item.promo_tag || null
    }];
  }));

  let ordering;
  try {
    const orderingResponse = await fetch('api/orders/options.php');
    if (!orderingResponse.ok) throw new Error('Order options unavailable');
    ordering = await orderingResponse.json();
    if (!Array.isArray(ordering.drink_options) || !Array.isArray(ordering.utensils)) throw new Error('Invalid order options');
  } catch (error) {
    showMenuUnavailable();
    return; // Keep the saved cart untouched until valid server options are available.
  }
  const drinks = new Map(ordering.drink_options.map(d => [String(d.id), d]));
  let utensilCart = {};
  const drinkSelect = document.getElementById('dish-drink');
  function drinkPrice(id) { return drinks.get(String(id))?.upgrade_price || 0; }
  function lineKey(id, drink) {
    const key = id + ':' + (drink || 'none');
    const base = byId.get(String(id));
    if (base && !byId.has(key)) byId.set(key, {...base, foodId: Number(id), drinkId: drink ? Number(drink) : null,
      basePrice: base.price, price: base.price + drinkPrice(drink),
      name: base.name + (base.category === 'meals' ? ' + ' + (drinks.get(String(drink))?.name || (drink ? 'Unavailable drink' : 'No Drink')) : '')});
    return key;
  }
  function utensilTotal() { return ordering.utensils.reduce((sum,u)=>sum+(utensilCart[u.code]||0)*u.price,0); }
  function utensilPayload() { return ordering.utensils.filter(u=>utensilCart[u.code]>0).map(u=>({code:u.code,quantity:utensilCart[u.code],expected_price:u.price})); }
  function appendUtensils(target, rows) { rows.forEach(u=> { const line=document.createElement('p'); line.textContent=u.name+' × '+u.quantity+' — '+money(u.unit_price*u.quantity); target.appendChild(line); }); }
  let category = 'all';
  let currentPage = 1;
  let selectedDishId = null;
  let cart = {};
  let removedFromCart = false;
  let reviewedItems = [];
  let reviewedUtensils = [];
  let reviewedRedeemPoints = false;
  let pendingRequestToken = null;
  let isPlacingOrder = false;
  let checkoutStep = 0;
  let wantsRedeemPoints = false;
  const redeemToggle = document.getElementById('redeem-points-toggle');
  const rewardsRules = (ordering && ordering.rewards_rules) || {
    discount_percent: 10,
    earn_unit_ntd: 100,
    earn_points_per_unit: 1,
    redeem_points_cost: 10,
    redeem_discount_ntd: 30,
  };
  function generateRequestToken() {
    if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
      const bytes = new Uint8Array(16);
      window.crypto.getRandomValues(bytes);
      return 'tb_' + Array.from(bytes, function (b) { return b.toString(16).padStart(2, '0'); }).join('');
    }
    return 'tb_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 14);
  }
  function currentMemberSession() {
    const api = window.TideBitesMember;
    return api && typeof api.getSession === 'function' ? api.getSession() : { authenticated: false, member: null };
  }

  // Preserve old cart quantities; never silently add a paid drink on migration.
  try {
    const saved = JSON.parse(localStorage.getItem(storageKey) || '{}');
    if (saved.version === 2 && Array.isArray(saved.lines)) {
      saved.lines.forEach(l=> {
        if (!byId.has(String(l.foodId)) || !Number.isInteger(l.quantity) || l.quantity<1 || l.quantity>99) { removedFromCart=true; return; }
        const key=lineKey(l.foodId,l.drinkId), item=byId.get(key);
        cart[key]=Math.min(99,(cart[key]||0)+l.quantity);
        if (l.price!==item.price || (l.basePrice!==undefined && l.basePrice!==item.basePrice) || (l.upgradePrice!==undefined && l.upgradePrice!==drinkPrice(item.drinkId)) || (l.drinkId && !drinks.has(String(l.drinkId)))) removedFromCart=true;
      });
      if ((saved.utensils||[]).some(u=>u.quantity>0 && !ordering.utensils.some(v=>v.code===u.code))) removedFromCart=true;
      ordering.utensils.forEach(u=> { const old=(saved.utensils||[]).find(v=>v.code===u.code); if(old && Number.isInteger(old.quantity)&&old.quantity>=0&&old.quantity<=u.max_quantity) { utensilCart[u.code]=old.quantity; if(old.expected_price!==u.price) removedFromCart=true; } });
    } else if (saved && typeof saved==='object' && !Array.isArray(saved)) {
      Object.entries(saved).forEach(([id,qty])=> { if(byId.has(id)&&Number.isInteger(qty)&&qty>0&&qty<=99) { cart[lineKey(id,null)]=qty; removedFromCart=true; } });
    }
  } catch(error) { cart={}; }

  const money = function (n) { return 'NT$' + n.toLocaleString('en-US'); };
  const clampQty = function (v) { return Math.min(99, Math.max(1, Number.parseInt(v, 10) || 1)); };
  const cartSubtotal = function () {
    return Object.entries(cart).reduce(function (sum, pair) { return sum + byId.get(pair[0]).price * pair[1]; }, 0);
  };
  function setReminder(id, show) {
    const el = document.getElementById(id);
    if (el) el.hidden = !show;
  }
  function cartAmounts() {
    const eligibleSubtotal = cartSubtotal();
    const utensils = utensilTotal();
    const subtotal = eligibleSubtotal + utensils;
    const session = currentMemberSession();
    const isMember = Boolean(session.authenticated && session.member);
    const availablePoints = isMember ? Math.max(0, Number(session.member.points_balance || 0)) : 0;
    const memberDiscount = isMember ? Math.floor((eligibleSubtotal + 5) / 10) : 0;
    const afterMemberDiscount = eligibleSubtotal - memberDiscount;
    const redeemCost = Number(rewardsRules.redeem_points_cost || 10);
    const redeemValue = Number(rewardsRules.redeem_discount_ntd || 30);
    const earnUnit = Number(rewardsRules.earn_unit_ntd || 100);
    const canRedeem = isMember && availablePoints >= redeemCost && afterMemberDiscount >= redeemValue;
    if (!canRedeem) wantsRedeemPoints = false;
    const pointsSpent = (canRedeem && wantsRedeemPoints) ? redeemCost : 0;
    const pointsDiscount = pointsSpent > 0 ? redeemValue : 0;
    const eligiblePayable = afterMemberDiscount - pointsDiscount;
    const pointsEarned = isMember ? Math.floor(eligiblePayable / earnUnit) : 0;
    const discount = memberDiscount + pointsDiscount;
    return {
      isMember: isMember,
      availablePoints: availablePoints,
      eligibleSubtotal: eligibleSubtotal,
      utensils: utensils,
      subtotal: subtotal,
      memberDiscount: memberDiscount,
      afterMemberDiscount: afterMemberDiscount,
      canRedeem: canRedeem,
      pointsSpent: pointsSpent,
      pointsDiscount: pointsDiscount,
      eligiblePayable: eligiblePayable,
      pointsEarned: pointsEarned,
      discount: discount,
      total: eligiblePayable + utensils,
    };
  }
  const cartQuantity = function () { return Object.values(cart).reduce(function (s, q) { return s + q; }, 0); };

  function saveCart() {
    try { localStorage.setItem(storageKey, JSON.stringify({version:2,lines:Object.entries(cart).map(([key,quantity])=>({foodId:byId.get(key).foodId,drinkId:byId.get(key).drinkId,quantity,price:byId.get(key).price,basePrice:byId.get(key).basePrice,upgradePrice:drinkPrice(byId.get(key).drinkId)})),utensils:utensilPayload()})); } catch (e) { }
    const count = cartQuantity();
    cartBadge.textContent = count;
    cartBadge.hidden = count === 0;
  }
  function notify(message) {
    const toast = document.getElementById('cart-toast');
    toast.textContent = message;
    toast.hidden = false;
    clearTimeout(notify.timeout);
    notify.timeout = setTimeout(function () { toast.hidden = true; }, 2500);
  }
  function openDialog(dialog) {
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
  }
  function closeDialog(dialog) { dialog.close ? dialog.close() : dialog.removeAttribute('open'); }
  function setOrderLoading(loading) {
    isPlacingOrder = loading;
    const placeButton = document.getElementById('place-order');
    const backButton = document.getElementById('back-to-cart');
    const closeButton = reviewDialog.querySelector('.tb-close');
    placeButton.disabled = loading;
    backButton.disabled = loading;
    closeButton.disabled = loading;
    placeButton.querySelector('span').textContent = loading
        ? 'Placing order…'
        : 'Place Order';
}

  dialogs.forEach(function (id) {
    const dialog = document.getElementById(id);
    dialog.addEventListener('click', function (event) {
        if (dialog === reviewDialog && isPlacingOrder) { return; }
        if (event.target === dialog) { closeDialog(dialog);}});
  });
  reviewDialog.addEventListener('cancel', function (event) {
    if (isPlacingOrder) {event.preventDefault();}
  });
  document.querySelectorAll('[data-close-dialog]').forEach(function (btn) {
    btn.addEventListener('click', function () { 
      const dialog = document.getElementById(btn.dataset.closeDialog);
      if (dialog === reviewDialog && isPlacingOrder) return;

      closeDialog(dialog);; });
  });

  // ===== 餐點圖片放大功能 =====
  const zoomButton = document.getElementById('enlarge-dish-photo');
  const lightbox = document.getElementById('image-lightbox');
  const lightboxImage = document.getElementById('lightbox-image');
  const closeZoomButton = document.getElementById('close-lightbox');

  if (zoomButton && lightbox && lightboxImage && closeZoomButton) {
    zoomButton.addEventListener('click', function (event) {
      event.preventDefault(); event.stopPropagation();
      const originalImage = document.getElementById('dish-dialog-image');
      if (!originalImage || !originalImage.src) return;
      lightboxImage.src = originalImage.currentSrc || originalImage.src;
      lightboxImage.alt = originalImage.alt;
      if (!lightbox.open) lightbox.showModal();
    });
    closeZoomButton.addEventListener('click', function () { lightbox.close(); });
    lightbox.addEventListener('click', function (event) {
      if (event.target === lightbox) {
        const rect = lightboxImage.getBoundingClientRect();
        const inside = event.clientX >= rect.left && event.clientX <= rect.right &&
          event.clientY >= rect.top && event.clientY <= rect.bottom;
        if (!inside) lightbox.close();
      }
    });
  }

  // ── Filtering & Pagination ──
  function showMenu() {
    const filtered = articles.filter(function (a) { return category === 'all' || a.dataset.category === category; });
    const totalPages = Math.max(1, Math.ceil(filtered.length / ITEMS_PER_PAGE));
    currentPage = Math.min(currentPage, totalPages);
    articles.forEach(function (a) { a.hidden = true; a.style.display = 'none'; });
    filtered.slice((currentPage - 1) * ITEMS_PER_PAGE, currentPage * ITEMS_PER_PAGE)
      .forEach(function (a) { a.hidden = false; a.style.display = ''; });
    bar.replaceChildren();
    bar.parentElement.style.display = totalPages <= 1 ? 'none' : '';
    if (totalPages > 1) {
      addPageButton('«', currentPage - 1, currentPage === 1, false);
      for (let p = 1; p <= totalPages; p++) addPageButton(String(p), p, false, p === currentPage);
      addPageButton('»', currentPage + 1, currentPage === totalPages, false);
    }
  }
  function addPageButton(label, page, disabled, active) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'w3-bar-item w3-button ' + (active ? 'w3-black' : 'w3-white w3-hover-black');
    button.textContent = label;
    button.disabled = disabled;
    if (active) button.setAttribute('aria-current', 'page');
    button.addEventListener('click', function () {
      currentPage = page; showMenu();
      document.getElementById('portfolio').scrollIntoView({ behavior: 'smooth' });
    });
    bar.appendChild(button);
  }
  filterButtons.forEach(function (button) {
    button.addEventListener('click', function () {
      category = button.dataset.category; currentPage = 1;
      filterButtons.forEach(function (btn) {
        btn.classList.toggle('w3-black', btn === button);
        btn.classList.toggle('w3-white', btn !== button);
      });
      showMenu();
    });
  });

  // ── Dish dialog ──
  function updateDishSubtotal() {
    const dish = byId.get(selectedDishId);
    if (!dish) return;
    const qty = clampQty(quantityInput.value);
    quantityInput.value = qty;
    document.getElementById('dish-subtotal').textContent = money((dish.price + (dish.category==='meals' ? drinkPrice(drinkSelect.value) : 0)) * qty);
  }
  function openDish(id) {
    const key = String(id);
    const dish = byId.get(key);
    if (!dish) {
      notify('This dish is no longer available.');
      return;}
    selectedDishId = key;
    drinkSelect.replaceChildren(...ordering.drink_options.map(d=>new Option(d.name+' — '+(d.upgrade_price ? '+'+money(d.upgrade_price) : 'Included'),String(d.id))),new Option('No Drink — No price adjustment',''));
    drinkSelect.value=String(ordering.drink_options.find(d=>d.is_default && d.upgrade_price===0)?.id || '');
    document.getElementById('dish-drink-field').hidden=dish.category!=='meals';
    const photo = document.getElementById('dish-dialog-image');
    photo.src = dish.image; photo.alt = dish.alt;
    const promoWrap = document.getElementById('dish-dialog-promo');
    if (promoWrap) {
      const badge = promoWrap.querySelector('.tb-promo-badge');
      if (dish.promoTag && badge) {
        badge.innerHTML = '<i class="fa fa-star" aria-hidden="true"></i> ' + escHtml(dish.promoTag);
        promoWrap.hidden = false;
      } else {
        promoWrap.hidden = true;
      }
    }
    document.getElementById('dish-dialog-title').textContent = dish.name;
    document.getElementById('dish-dialog-meta').textContent =
      (dish.category === 'meals' ? 'Meals' : (dish.category === 'drinks' ? 'Drinks' : 'Desserts')) + ' · ' + money(dish.price);
    document.getElementById('dish-dialog-desc').textContent = dish.description;
    quantityInput.value = 1;
    updateDishSubtotal();
    openDialog(dishDialog);
  }
  articles.forEach(function (article) {
    article.addEventListener('click', function () { openDish(article.dataset.id); });
    article.addEventListener('keydown', function (event) {
      if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openDish(article.dataset.id); }
    });
  });
  // Shared menu bridge for Today's Recommendations (js/recommendations.js) and A's future UI hooks.
  window.TideBitesMenu = {
    openDish: openDish,
    getDish: function (id) {
      const dish = byId.get(String(id));
      return dish ? { ...dish } : null;
    },
    getMenu: function () {
      return menu.map(function (item) { return { ...item }; });
    },
    shortDescription: shortDescription,
    formatPrice: money,
  };
  document.addEventListener('click', function (event) {
    const trigger = event.target.closest('[data-open-dish]');
    if (!trigger) return;
    event.preventDefault();
    openDish(trigger.dataset.openDish);
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    const trigger = event.target.closest('[data-open-dish]');
    if (!trigger || trigger.tagName === 'BUTTON' || trigger.tagName === 'A') return;
    event.preventDefault();
    openDish(trigger.dataset.openDish);
  });
  window.dispatchEvent(new CustomEvent('tidebites:menu-ready'));
  document.getElementById('dish-minus').addEventListener('click', function () {
    quantityInput.value = Math.max(1, clampQty(quantityInput.value) - 1); updateDishSubtotal();
  });
  document.getElementById('dish-plus').addEventListener('click', function () {
    quantityInput.value = Math.min(99, clampQty(quantityInput.value) + 1); updateDishSubtotal();
  });
  drinkSelect.addEventListener('change', updateDishSubtotal);
  quantityInput.addEventListener('change', updateDishSubtotal);
  quantityInput.addEventListener('input', function () { if (quantityInput.value !== '') updateDishSubtotal(); });
  document.getElementById('add-to-cart').addEventListener('click', function () {
    if (!selectedDishId) return;
    const qty = clampQty(quantityInput.value);
    const key=lineKey(selectedDishId,byId.get(selectedDishId).category==='meals'?drinkSelect.value:null);
    const total=Object.entries(cart).reduce((n,[k,q])=>n+(byId.get(k).foodId===Number(selectedDishId)?q:0),0);
    if(total+qty>99) { notify('Maximum 99 of each food per order.'); return; }
    cart[key] = (cart[key] || 0) + qty;
    saveCart(); closeDialog(dishDialog); notify('Added to cart!');
  });

  // ── Three-step checkout: keep the same fields and API contract ──
  function setCheckoutStep(step) {
    if (step > 0 && cartQuantity() === 0) step = 0;
    checkoutStep = step;
    document.getElementById('cart-title').textContent = step === 0 ? 'Your Cart' : 'Checkout';
    document.getElementById('checkout-progress').hidden = step === 0;
    document.getElementById('cart-items').hidden = step > 1;
    document.getElementById('utensil-section').hidden = step !== 0;
    document.getElementById('utensil-summary').hidden = step !== 1 || utensilPayload().length === 0;
    document.getElementById('cart-actions').hidden = step !== 0;
    document.getElementById('cart-checkout').hidden = step === 0;
    for (let i = 1; i <= 3; i++) document.getElementById('checkout-step-' + i).hidden = step !== i;
    cartDialog.classList.toggle('confirming-items', step === 1);
    document.querySelectorAll('#checkout-progress .checkout-step').forEach(function (item) {
      const n = Number(item.dataset.step);
      item.classList.toggle('active', n === step);
      item.classList.toggle('completed', n < step);
      item.querySelector('.step-circle').textContent = n < step ? '✓' : String(n);
      if (n === step) item.setAttribute('aria-current', 'step');
      else item.removeAttribute('aria-current');
    });
    document.querySelector('#checkout-back span').textContent = step === 1 ? 'Back to Cart' : 'Back';
    document.getElementById('checkout-next').hidden = step === 3;
    document.getElementById('review-order').hidden = step !== 3;
    updatePickupWarning();
    cartDialog.scrollTop = 0;
  }
  // ── Cart dialog ──
  function renderCart() {
    const container = document.getElementById('cart-items');
    container.replaceChildren();
    const entries = Object.entries(cart);
    document.getElementById('start-checkout').disabled = entries.length === 0;
    if (entries.length === 0) setCheckoutStep(0);
    if (entries.length === 0) {
      const empty = document.createElement('p');
      empty.className = 'tb-muted';
      empty.textContent = 'Your cart is empty. Choose a dish to get started!';
      container.appendChild(empty);
    }
    entries.forEach(function ([id, qty]) {
      const item = byId.get(id);
      const row = document.createElement('div'); row.className = 'tb-cart-row';
      const img = document.createElement('img'); img.src = item.image; img.alt = item.alt;
      const info = document.createElement('div');
      const name = document.createElement('strong'); name.textContent = item.name;
      const price = document.createElement('p');
      price.textContent = money(item.price) + ' × ' + qty + ' = ' + money(item.price * qty);
      const controls = document.createElement('div'); controls.className = 'tb-cart-controls';
      function addControl(label, action, ariaLabel) {
        const b = document.createElement('button'); b.type = 'button'; b.textContent = label;
        b.setAttribute('aria-label', ariaLabel); b.addEventListener('click', action); controls.appendChild(b);
      }
      addControl('−', function () { changeCartQty(id, -1); }, 'Decrease ' + item.name);
      const number = document.createElement('span'); number.textContent = String(qty); controls.appendChild(number);
      addControl('+', function () { changeCartQty(id, 1); }, 'Increase ' + item.name);
      addControl('Remove', function () { delete cart[id]; saveCart(); renderCart(); }, 'Remove ' + item.name);
      info.append(name, price, controls); row.append(img, info); container.appendChild(row);
    });
    const toolArea = document.getElementById('utensil-controls');
    if (!toolArea.childElementCount) {
      ordering.utensils.forEach(function (utensil) {
        const row = document.createElement('div');
        row.className = 'utensil-row';
        row.dataset.code = utensil.code;
        const details = document.createElement('div');
        details.className = 'utensil-description';
        const name = document.createElement('strong');
        name.textContent = utensil.name;
        const price = document.createElement('small');
        price.textContent = money(utensil.price) + ' each';
        details.append(name, price);
        const controls = document.createElement('div');
        controls.className = 'tb-cart-controls utensil-stepper';
        function button(label, delta) {
          const control = document.createElement('button');
          control.type = 'button';
          control.textContent = label;
          control.setAttribute('aria-label', (delta < 0 ? 'Decrease ' : 'Increase ') + utensil.name);
          control.dataset.delta = delta;
          control.addEventListener('click', function () {
            if (checkoutStep !== 0) return;
            const quantity = (utensilCart[utensil.code] || 0) + delta;
            if (quantity < 0 || quantity > Math.min(10, utensil.max_quantity)) return;
            utensilCart[utensil.code] = quantity;
            saveCart();
            renderCart();
          });
          return control;
        }
        const quantity = document.createElement('output');
        quantity.setAttribute('aria-label', utensil.name + ' quantity');
        controls.append(button('−', -1), quantity, button('+', 1));
        row.append(details, controls);
        toolArea.appendChild(row);
      });
    }
    toolArea.querySelectorAll('.utensil-row').forEach(function (row) {
      const quantity = utensilCart[row.dataset.code] || 0;
      const utensil = ordering.utensils.find(u => u.code === row.dataset.code);
      row.querySelector('output').textContent = quantity;
      row.querySelector('[data-delta="-1"]').disabled = quantity === 0;
      row.querySelector('[data-delta="1"]').disabled = quantity >= Math.min(10, utensil.max_quantity);
    });
    const selectedUtensils = utensilPayload();
    const summary = document.getElementById('utensil-summary-items');
    summary.replaceChildren();
    appendUtensils(summary, selectedUtensils.map(u => ({
      ...u, name: ordering.utensils.find(v => v.code === u.code).name, unit_price: u.expected_price
    })));
    document.getElementById('utensil-summary').hidden = checkoutStep !== 1 || selectedUtensils.length === 0;
    document.getElementById('utensil-subtotal').textContent = money(utensilTotal());
    document.getElementById('cart-utensil-total').textContent = money(utensilTotal());
    const amounts = cartAmounts();
    document.getElementById('cart-preview-total').textContent = money(amounts.subtotal);
    document.getElementById('cart-subtotal').textContent = money(amounts.eligibleSubtotal);
    document.getElementById('cart-total').textContent = money(amounts.total);

    // B-3 Cart preview banner & Checkout Step 2 live rewards breakdown.
    const cartPreview = document.getElementById('cart-member-preview');
    const cartPreviewText = document.getElementById('cart-member-preview-text');
    const cartPreviewSignIn = document.getElementById('cart-member-preview-signin');
    if (cartPreview && cartPreviewText) {
      if (entries.length === 0) {
        cartPreview.hidden = true;
      } else if (amounts.isMember) {
        cartPreviewText.textContent =
          'Member 10% off (−' + money(amounts.memberDiscount) + ') · Est. Total ' + money(amounts.total) +
          ' · Earn +' + amounts.pointsEarned + (amounts.pointsEarned === 1 ? ' pt' : ' pts');
        if (cartPreviewSignIn) cartPreviewSignIn.hidden = true;
        cartPreview.hidden = false;
      } else {
        cartPreviewText.textContent = 'Members save 10% on food & drinks and earn reward points.';
        if (cartPreviewSignIn) cartPreviewSignIn.hidden = false;
        cartPreview.hidden = false;
      }
    }

    const rewardsBox = document.getElementById('checkout-rewards-box');
    const guestHint = document.getElementById('checkout-guest-perk-hint');
    const availPointsEl = document.getElementById('checkout-available-points');
    const redeemLabel = document.getElementById('redeem-points-label');
    const redeemHint = document.getElementById('redeem-points-hint');
    const memberDiscRow = document.getElementById('cart-member-discount-row');
    const memberDiscVal = document.getElementById('cart-member-discount');
    const pointsDiscRow = document.getElementById('cart-points-discount-row');
    const pointsDiscVal = document.getElementById('cart-points-discount');
    const earnRow = document.getElementById('cart-points-earn-row');
    const earnVal = document.getElementById('cart-points-earn');

    if (rewardsBox) rewardsBox.hidden = !amounts.isMember;
    if (guestHint) guestHint.hidden = amounts.isMember;
    if (availPointsEl) availPointsEl.textContent = amounts.availablePoints + (amounts.availablePoints === 1 ? ' pt available' : ' pts available');
    if (redeemToggle) {
      redeemToggle.disabled = !amounts.canRedeem;
      redeemToggle.checked = Boolean(amounts.canRedeem && wantsRedeemPoints);
    }
    if (redeemLabel) redeemLabel.classList.toggle('is-disabled', !amounts.canRedeem);
    if (redeemHint) {
      if (!amounts.isMember) {
        redeemHint.textContent = '';
      } else if (amounts.availablePoints < 10) {
        const need = 10 - amounts.availablePoints;
        redeemHint.textContent = 'You need ' + need + ' more ' + (need === 1 ? 'pt' : 'pts') + ' (10 pts required) to redeem NT$30 off.';
      } else if (amounts.afterMemberDiscount < 30) {
        redeemHint.textContent = 'Eligible food & drinks after 10% discount must be at least NT$30 to redeem points.';
      } else {
        redeemHint.textContent = 'Optional · Combinable with your 10% member discount (1× per order; utensils excluded).';
      }
    }
    if (memberDiscRow && memberDiscVal) {
      memberDiscRow.hidden = !amounts.isMember;
      memberDiscVal.textContent = '−' + money(amounts.memberDiscount);
    }
    if (pointsDiscRow && pointsDiscVal) {
      pointsDiscRow.hidden = amounts.pointsDiscount <= 0;
      pointsDiscVal.textContent = '−' + money(amounts.pointsDiscount);
    }
    if (earnRow && earnVal) {
      earnRow.hidden = !amounts.isMember;
      earnVal.textContent = '+' + amounts.pointsEarned + (amounts.pointsEarned === 1 ? ' pt' : ' pts');
    }
  }
  if (redeemToggle) {
    redeemToggle.addEventListener('change', function () {
      wantsRedeemPoints = Boolean(redeemToggle.checked);
      pendingRequestToken = null;
      renderCart();
    });
  }
  function changeCartQty(id, delta) {
    const total=Object.entries(cart).reduce((n,[k,q])=>n+(byId.get(k).foodId===byId.get(id).foodId?q:0),0);
    if(delta>0 && total>=99) return;
    const newQty = cart[id] + delta;
    if (newQty <= 0) delete cart[id]; else cart[id] = Math.min(99, newQty);
    saveCart(); renderCart();
  }
  document.getElementById('open-cart').addEventListener('click', function () {
    if (window.innerWidth <= 992) w3_close();
    loadOrderOptions(); // pickup times depend on the current time; refresh them each time
    renderCart(); setCheckoutStep(0); openDialog(cartDialog);
  });
  document.getElementById('start-checkout').addEventListener('click', function () {
    if (cartQuantity() > 0 && !isPlacingOrder) setCheckoutStep(1);
  });
  // ── Member checkout autofill & banner (B-2) ──
  const nameField = document.getElementById('customer-name');
  const phoneField = document.getElementById('customer-phone');
  const memberBanner = document.getElementById('checkout-member-banner');
  const memberBannerText = document.getElementById('checkout-member-banner-text');
  const memberBannerBtn = document.getElementById('checkout-member-signin');
  const contactEdited = { name: false, phone: false };
  const lastAutofilled = { name: '', phone: '' };

  function syncMemberCheckout() {
    const api = window.TideBitesMember;
    const session = api && typeof api.getSession === 'function' ? api.getSession() : { authenticated: false, member: null };
    if (session.authenticated && session.member) {
      if (memberBanner && memberBannerText) {
        memberBannerText.textContent = 'Ordering as ' + session.member.name + ' (Member). You can edit name or phone below for this order without changing your saved profile.';
        memberBanner.hidden = false;
      }
      if (memberBannerBtn) memberBannerBtn.hidden = true;
      if (nameField && (!contactEdited.name || nameField.value.trim() === '')) {
        nameField.value = session.member.name;
        lastAutofilled.name = session.member.name;
        contactEdited.name = false;
      }
      if (phoneField && (!contactEdited.phone || phoneField.value.trim() === '')) {
        phoneField.value = session.member.phone;
        lastAutofilled.phone = session.member.phone;
        contactEdited.phone = false;
      }
    } else {
      if (memberBanner && memberBannerText) {
        memberBannerText.textContent = 'Ordering as Guest. Sign in anytime to auto-fill contact info and save orders to your history.';
        memberBanner.hidden = false;
      }
      if (memberBannerBtn) memberBannerBtn.hidden = false;
      if (nameField && lastAutofilled.name && nameField.value === lastAutofilled.name) {
        nameField.value = '';
      }
      if (phoneField && lastAutofilled.phone && phoneField.value === lastAutofilled.phone) {
        phoneField.value = '';
      }
      lastAutofilled.name = '';
      lastAutofilled.phone = '';
      contactEdited.name = false;
      contactEdited.phone = false;
      wantsRedeemPoints = false;
    }
    pendingRequestToken = null;
    renderCart();
  }
  if (nameField) {
    nameField.addEventListener('input', function () { contactEdited.name = true; });
  }
  window.addEventListener('tidebites:member-changed', function () {
    syncMemberCheckout();
    loadOrderOptions();
  });

  document.getElementById('checkout-next').addEventListener('click', function () {
    if (checkoutStep < 1 || checkoutStep >= 3 || isPlacingOrder) return;
    setCheckoutStep(checkoutStep + 1);
    if (checkoutStep === 3) {
      loadOrderOptions();
      syncMemberCheckout();
    }
  });
  document.getElementById('checkout-back').addEventListener('click', function () {
    if (checkoutStep > 0 && !isPlacingOrder) setCheckoutStep(checkoutStep - 1);
  });

  // ── Phone validation (same rule as api/orders/place.php) ──
  function phoneError(value) {
    if (!/^\+?[0-9 ()-]+$/.test(value)) return 'Use digits, spaces, hyphens, parentheses and an optional leading +.';
    const digits = value.replace(/\D/g, '').length;
    if (digits < 8 || digits > 15) return 'Enter a phone number with 8–15 digits.';
    return '';
  }
  phoneField.addEventListener('input', function () { contactEdited.phone = true; phoneField.setCustomValidity(''); });

  // ── Shared receipt-style renderer for Order Summary & Order Complete (P14, P19, P21) ──
  function renderOrderReceipt(target, receipt) {
    target.replaceChildren();
    const wrap = document.createElement('div');
    wrap.className = 'tb-receipt';

    function makeSection(title) {
      const sec = document.createElement('section');
      sec.className = 'tb-receipt-section';
      const h = document.createElement('h3');
      h.className = 'tb-receipt-heading';
      h.textContent = title;
      sec.appendChild(h);
      wrap.appendChild(sec);
      return sec;
    }

    function addRow(sec, labelText, valueText, opts) {
      const options = opts || {};
      const row = document.createElement('div');
      row.className = 'tb-receipt-row' + (options.rowClass ? ' ' + options.rowClass : '');

      const left = document.createElement('div');
      left.className = 'tb-receipt-label';
      const main = document.createElement('span');
      main.className = 'tb-receipt-label-main';
      main.textContent = labelText;
      left.appendChild(main);
      if (options.subText) {
        const sub = document.createElement('small');
        sub.className = 'tb-receipt-sub';
        sub.textContent = options.subText;
        left.appendChild(sub);
      }

      const right = document.createElement('div');
      right.className = 'tb-receipt-value' + (options.valueClass ? ' ' + options.valueClass : '');
      right.textContent = valueText;

      row.append(left, right);
      sec.appendChild(row);
    }

    // 1. Your Selections
    const selSec = makeSection('Your Selections');
    receipt.items.forEach(function (it) {
      addRow(selSec, it.title, it.amountText, {
        subText: it.subText || '',
        valueClass: 'tb-receipt-amount',
      });
    });
    if (receipt.utensils && receipt.utensils.length > 0) {
      receipt.utensils.forEach(function (u) {
        addRow(selSec, 'Utensil: ' + u.name + ' × ' + u.quantity, money(u.unit_price * u.quantity), {
          valueClass: 'tb-receipt-amount',
        });
      });
    }

    // 2. Pickup Information
    const pickSec = makeSection('Pickup Information');
    addRow(pickSec, 'Name', receipt.pickup.name);
    addRow(pickSec, 'Phone', receipt.pickup.phone);
    addRow(pickSec, 'Pickup Location', receipt.pickup.location);
    addRow(pickSec, 'Pickup Date & Time', receipt.pickup.time + ' (Taipei)');
    if (receipt.pickup.isPreorder) {
      addRow(pickSec, 'Order Schedule', 'Advance Preorder');
      if (receipt.pickup.cancelDeadline) {
        addRow(pickSec, 'Free Cancellation Until', receipt.pickup.cancelDeadline + ' (Taipei)');
      }
    }
    addRow(pickSec, 'Notes', receipt.pickup.notes || '(None)', { rowClass: 'tb-receipt-row-notes' });

    // 3. Payment Summary
    const paySec = makeSection('Payment Summary');
    addRow(paySec, 'Food & Drinks', money(receipt.payment.foodDrinks), { valueClass: 'tb-receipt-amount' });
    addRow(paySec, 'Utensils', money(receipt.payment.utensils), { valueClass: 'tb-receipt-amount' });
    if (receipt.payment.memberDiscount > 0) {
      addRow(paySec, 'Member Discount (10%)', '−' + money(receipt.payment.memberDiscount), {
        valueClass: 'tb-receipt-amount tb-receipt-discount',
      });
    }
    if (receipt.payment.pointsDiscount > 0) {
      addRow(paySec, 'Points Redeemed (' + receipt.payment.pointsSpent + ' pts)', '−' + money(receipt.payment.pointsDiscount), {
        valueClass: 'tb-receipt-amount tb-receipt-discount',
      });
    }
    addRow(paySec, 'Total', money(receipt.payment.total), {
      rowClass: 'tb-receipt-total-row',
      valueClass: 'tb-receipt-amount tb-receipt-total-amount',
    });
    addRow(paySec, 'Payment Method', 'Pay on Pickup');
    if (receipt.rewards.mode === 'complete') {
      const payNote = document.createElement('p');
      payNote.className = 'tb-receipt-guest-note';
      payNote.textContent = 'Please pay the total amount when you pick up your order.';
      paySec.appendChild(payNote);
    }

    // 4. Rewards Information
    const rewSec = makeSection('Rewards Information');
    if (receipt.rewards.isMember) {
      const earned = Number(receipt.rewards.pointsEarned || 0);
      const isDeferred = Boolean(receipt.rewards.isPreorder && !receipt.rewards.pointsCredited);
      const earnedLabel = isDeferred
        ? 'Expected Points (Pending Pickup)'
        : (receipt.rewards.mode === 'review' ? 'Estimated Points to Earn' : 'Points Earned');
      addRow(rewSec, earnedLabel, '+' + earned + (earned === 1 ? ' pt' : ' pts'), {
        valueClass: 'tb-receipt-amount tb-receipt-points',
      });
      if (Number(receipt.rewards.pointsSpent || 0) > 0) {
        const spentLabel = receipt.rewards.mode === 'review' ? 'Points to Redeem' : 'Points Redeemed';
        addRow(rewSec, spentLabel, '−' + Number(receipt.rewards.pointsSpent) + ' pts', {
          valueClass: 'tb-receipt-amount',
        });
      }
      if (receipt.rewards.mode === 'complete' && typeof receipt.rewards.pointsBalanceAfter === 'number') {
        addRow(rewSec, 'Current Points Balance', receipt.rewards.pointsBalanceAfter + (receipt.rewards.pointsBalanceAfter === 1 ? ' pt' : ' pts'), {
          valueClass: 'tb-receipt-amount',
        });
      }
      if (isDeferred) {
        const noteEl = document.createElement('p');
        noteEl.className = 'tb-receipt-guest-note';
        noteEl.textContent = 'Preorder points are credited to your balance once pickup is confirmed completed. If cancelled at least 24 hours before pickup, any redeemed points are refunded.';
        rewSec.appendChild(noteEl);
      }
    } else {
      const guestNote = document.createElement('p');
      guestNote.className = 'tb-receipt-guest-note';
      guestNote.textContent = receipt.rewards.mode === 'review'
        ? 'Guest checkout — sign in as a member to enjoy 10% off, preorder up to 7 days ahead, and earn reward points.'
        : 'Guest order — no reward points were earned for this order.';
      rewSec.appendChild(guestNote);
    }

    target.appendChild(wrap);
  }

  // ── Review Order: validate fields, fetch authoritative server quote, and build summary ──
  document.getElementById('review-order').addEventListener('click', async function () {
    if (checkoutStep !== 3 || cartQuantity() === 0 || isPlacingOrder) return;

    const nameInput = document.getElementById('customer-name');
    const phoneInput = phoneField;
    const pickup = pickupSelect;

    if (pickupStatus !== 'ready') {
      alert(pickupStatus === 'loading'
        ? 'Pickup locations are still loading. Please try again in a moment.'
        : 'Pickup locations are unavailable. Please reload the page.');
      return;
    }
    if (!nameInput.value.trim()) { nameInput.reportValidity(); nameInput.focus(); return; }
    phoneInput.setCustomValidity('');
    if (!phoneInput.value.trim()) { phoneInput.reportValidity(); phoneInput.focus(); return; }
    if (!pickup.value) { pickup.reportValidity(); pickup.focus(); return; }
    if (!pickupSchedule || !pickupSchedule.accepting) {
      alert((pickupSchedule && pickupSchedule.message) || 'No pickup times are available right now.');
      return;
    }
    const chosenDateEntry = selectedPickupDateEntry();
    if (!chosenDateEntry) {
      alert('Please select a valid pickup date.');
      if (pickupDateSelect) pickupDateSelect.focus();
      return;
    }
    if (!pickupTimeSelect.value) { pickupTimeSelect.reportValidity(); pickupTimeSelect.focus(); return; }
    phoneInput.setCustomValidity(phoneError(phoneInput.value.trim()));
    if (!phoneInput.checkValidity()) { phoneInput.reportValidity(); phoneInput.focus(); return; }

    reviewedItems = Object.entries(cart).map(function ([id, qty]) {
      const item = byId.get(id);
      return { id: item.foodId, quantity: qty, expected_price: item.basePrice, drink_id: item.drinkId, expected_drink_upgrade_price: drinkPrice(item.drinkId) };
    });
    if (reviewedItems.some(i => i.drink_id && !drinks.has(String(i.drink_id)))) {
      alert('Remove the unavailable drink combination and choose your meal again.');
      return;
    }
    reviewedUtensils = utensilPayload();
    const localAmounts = cartAmounts();
    reviewedRedeemPoints = Boolean(localAmounts.canRedeem && wantsRedeemPoints);

    // Fetch authoritative server quote so Review reflects exact backend pricing & point eligibility.
    let quoteData = null;
    try {
      const qRes = await fetch('api/orders/quote.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          items: reviewedItems,
          utensils: reviewedUtensils,
          redeem_points: reviewedRedeemPoints,
        }),
      });
      const qJson = await qRes.json().catch(function () { return null; });
      if (!qRes.ok) {
        if (qJson && ['ORDER_OPTIONS_CHANGED', 'DRINK_UNAVAILABLE', 'ITEM_UNAVAILABLE'].includes(qJson.code)) {
          alert(qJson.error);
          saveCart();
          window.location.reload();
          return;
        }
        if (qJson && ['INSUFFICIENT_POINTS', 'REDEMPTION_MIN_NOT_MET', 'MEMBER_ONLY_REWARD'].includes(qJson.code)) {
          wantsRedeemPoints = false;
          if (window.TideBitesMember) await window.TideBitesMember.reloadSession();
          renderCart();
          setCheckoutStep(2);
          alert(qJson.error);
          return;
        }
        alert((qJson && qJson.error) || 'Could not verify order pricing. Please try again.');
        return;
      }
      quoteData = qJson && qJson.quote ? qJson.quote : null;
    } catch (quoteErr) {
      alert('Network error while verifying order total. Please try again.');
      return;
    }

    // Generate a fresh idempotency request_token for this confirmed review snapshot.
    pendingRequestToken = generateRequestToken();

    const summary = document.getElementById('review-details');
    const note = document.getElementById('cart-note').value.trim();
    const q = quoteData || {
      eligible_subtotal: localAmounts.eligibleSubtotal,
      utensil_amount: localAmounts.utensils,
      subtotal: localAmounts.subtotal,
      member_discount_amount: localAmounts.memberDiscount,
      points_discount_amount: localAmounts.pointsDiscount,
      points_spent: localAmounts.pointsSpent,
      points_earned: localAmounts.pointsEarned,
      total_amount: localAmounts.total,
    };
    const reviewSelectionItems = Object.entries(cart).map(function ([id, qty]) {
      const lineItem = byId.get(id);
      const baseDish = byId.get(String(lineItem.foodId));
      const dishTitle = (baseDish ? baseDish.name : lineItem.name) + ' × ' + qty;
      let drinkSub = '';
      if (lineItem.category === 'meals') {
        const dOpt = lineItem.drinkId ? drinks.get(String(lineItem.drinkId)) : null;
        if (dOpt) {
          drinkSub = 'Drink: ' + dOpt.name + (dOpt.upgrade_price > 0 ? ' (+' + money(dOpt.upgrade_price) + ')' : ' (Included)');
        } else {
          drinkSub = 'Drink: No Drink';
        }
      }
      return {
        title: dishTitle,
        subText: drinkSub,
        amountText: money(qty * lineItem.price),
      };
    });
    const reviewUtensilItems = reviewedUtensils.map(function (u) {
      const meta = ordering.utensils.find(function (v) { return v.code === u.code; });
      return { code: u.code, quantity: u.quantity, name: meta ? meta.name : u.code, unit_price: u.expected_price };
    });
    const reviewIsPreorder = Boolean(chosenDateEntry && chosenDateEntry.is_preorder);
    renderOrderReceipt(summary, {
      items: reviewSelectionItems,
      utensils: reviewUtensilItems,
      pickup: {
        name: nameInput.value.trim(),
        phone: phoneInput.value.trim(),
        location: pickup.value,
        time: pickupTimeLabel(pickupTimeSelect.value),
        isPreorder: reviewIsPreorder,
        cancelDeadline: null,
        notes: note,
      },
      payment: {
        foodDrinks: Number(q.eligible_subtotal || 0),
        utensils: Number(q.utensil_amount || 0),
        memberDiscount: Number(q.member_discount_amount || 0),
        pointsDiscount: Number(q.points_discount_amount || 0),
        pointsSpent: Number(q.points_spent || 0),
        total: Number(q.total_amount || 0),
      },
      rewards: {
        mode: 'review',
        isMember: Boolean(localAmounts.isMember || q.points_earned > 0 || q.points_spent > 0),
        isPreorder: reviewIsPreorder,
        pointsCredited: false,
        pointsEarned: Number(q.points_earned || 0),
        pointsSpent: Number(q.points_spent || 0),
      },
    });
    closeDialog(cartDialog); openDialog(reviewDialog);
  });

  document.getElementById('back-to-cart').addEventListener('click', function () {
    if (isPlacingOrder) return; closeDialog(reviewDialog); renderCart(); setCheckoutStep(3); openDialog(cartDialog); loadOrderOptions();
  });

  // ── Place Order: POST to API (B: api/orders/place.php) ──
  document.getElementById('place-order').addEventListener('click', async function () {
    if ( isPlacingOrder || !reviewDialog.open || cartQuantity() === 0) return;
    setOrderLoading(true);
    
    try {
      const items = reviewedItems;
      if (!pendingRequestToken) pendingRequestToken = generateRequestToken();
      const payloadBody = JSON.stringify({
        customer_name: document.getElementById('customer-name').value.trim(),
        phone: document.getElementById('customer-phone').value.trim(),
        delivery_location: document.getElementById('pickup-location').value,
        notes: document.getElementById('cart-note').value.trim(),
        pickup_time: pickupTimeSelect.value,
        utensils: reviewedUtensils,
        items: items,
        redeem_points: reviewedRedeemPoints,
        request_token: pendingRequestToken
      });
      function buildOrderHeaders() {
        const headers = { 'Content-Type': 'application/json' };
        if (window.TideBitesMember && window.TideBitesMember.isAuthenticated()) {
          const csrf = window.TideBitesMember.getCsrfToken();
          if (csrf) headers['X-CSRF-Token'] = csrf;
        }
        return headers;
      }
      let res;
      try {
        res = await fetch('api/orders/place.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: buildOrderHeaders(),
          body: payloadBody
        });
      } catch (networkError) {
        // fetch() only rejects when the request never reached the server.
        alert('Network error. Please check your connection and try again.');
        return;
      }

      // The server may answer with a non-JSON page (e.g. a PHP fatal error).
      let data = null;
      try { data = await res.json(); } catch (parseError) { data = null; }

      // Retry once if the member CSRF token rotated in another tab.
      if (res.status === 403 && data && data.code === 'CSRF_INVALID' && window.TideBitesMember) {
        await window.TideBitesMember.reloadSession();
        if (window.TideBitesMember.isAuthenticated()) {
          try {
            res = await fetch('api/orders/place.php', {
              method: 'POST',
              credentials: 'same-origin',
              headers: buildOrderHeaders(),
              body: payloadBody
            });
            try { data = await res.json(); } catch (parseError) { data = null; }
          } catch (networkError) {
            alert('Network error. Please check your connection and try again.');
            return;
          }
        }
      }

      if (!res.ok) {
        if (res.status === 409 && data && data.code === 'PRICE_CHANGED' && Array.isArray(data.price_changes)) {
            const changes = data.price_changes.map(function (item) { return item.name + ': ' + money(item.old_price) + ' → ' + money(item.new_price);});
            alert( 'Menu prices have changed:\n\n' + changes.join('\n') + '\n\nPlease review your order again.');
            saveCart();
            window.location.reload();
            return;
        }
        if (res.status === 422 && data && data.code === 'ITEM_UNAVAILABLE') {
            // Reloading re-fetches the menu; the saved cart drops inactive items and shows a notice.
            const names = (Array.isArray(data.unavailable_ids) ? data.unavailable_ids : [])
              .map(function (id) { const dish = byId.get(String(id)); return dish ? dish.name : null; })
              .filter(Boolean);
            alert('Some items in your cart are no longer available' + (names.length ? ':\n\n' + names.join('\n') : '.') +
              '\n\nThe page will reload so you can update your cart.');
            saveCart();
            window.location.reload();
            return;
        }
        if (res.status === 422 && data && ['PICKUP_TIME_UNAVAILABLE', 'MEMBER_PREORDER_REQUIRED', 'PICKUP_DATE_OUT_OF_RANGE'].includes(data.code)) {
            if (data.pickup_schedule) renderPickupTimes(data.pickup_schedule);
            alert(data.error || 'The selected pickup date or time is no longer available. Please choose another slot.');
            closeDialog(reviewDialog); renderCart(); setCheckoutStep(3); openDialog(cartDialog);
            return;
        }
        if (data && ['INSUFFICIENT_POINTS', 'REDEMPTION_MIN_NOT_MET', 'MEMBER_ONLY_REWARD'].includes(data.code)) {
          wantsRedeemPoints = false;
          reviewedRedeemPoints = false;
          pendingRequestToken = null;
          if (window.TideBitesMember) await window.TideBitesMember.reloadSession();
          alert(data.error);
          closeDialog(reviewDialog); renderCart(); setCheckoutStep(2); openDialog(cartDialog);
          return;
        }
        if(data && ['ORDER_OPTIONS_CHANGED','DRINK_UNAVAILABLE'].includes(data.code)) { alert(data.error); saveCart(); window.location.reload(); return; }
        alert((data && data.error) || 'The server could not process your order (HTTP ' + res.status + '). Please try again later.');
        return;
      }

      if (!data || !Number.isInteger(data.order_id) || !Array.isArray(data.items)) {
        // Status was OK, so the order may have been saved; avoid encouraging a duplicate.
        alert('Your order may have been received, but the confirmation could not be read. Please do not place it again right away; contact TideBites to check your order.');
        return;
      }

      // Clear state as soon as the order is confirmed, before rendering the summary.
      cart = {};
      utensilCart = {};
      wantsRedeemPoints = false;
      reviewedRedeemPoints = false;
      pendingRequestToken = null;
      saveCart();
      document.getElementById('cart-note').value = '';
      document.getElementById('pickup-location').value = '';
      pickupTimeSelect.value = '';
      document.getElementById('customer-name').value = '';
      document.getElementById('customer-phone').value = '';
      contactEdited.name = false;
      contactEdited.phone = false;
      lastAutofilled.name = '';
      lastAutofilled.phone = '';
      renderCart();
      window.dispatchEvent(new CustomEvent('tidebites:order-placed', {
        detail: {
          orderId: data.order_id,
          orderType: data.order_type || 'guest',
          pointsBalanceAfter: typeof data.points_balance_after === 'number' ? data.points_balance_after : null,
          idempotentReplay: Boolean(data.idempotent_replay),
        }
      }));

      // Show order ID in complete dialog.
      const orderIdEl = document.getElementById('complete-order-id');
      if (orderIdEl) orderIdEl.textContent = '#' + data.order_id;

      // Render the actual order details returned by the server using the shared receipt layout.
      const completeDetails = document.getElementById('complete-details');
      const completeItems = data.items.map(function (item) {
        const upg = Number(item.drink_upgrade_unit_price || 0);
        let drinkSub = '';
        if (item.drink_choice) {
          if (item.drink_name) {
            drinkSub = 'Drink: ' + item.drink_name + (upg > 0 ? ' (+' + money(upg) + ')' : ' (Included)');
          } else {
            drinkSub = 'Drink: No Drink';
          }
        }
        return {
          title: item.name + ' × ' + item.quantity,
          subText: drinkSub,
          amountText: money((Number(item.unit_price || 0) + upg) * Number(item.quantity || 1)),
        };
      });
      const completeUtensilsAmt = Number(data.utensil_amount || 0);
      const completeFoodAmt = typeof data.eligible_subtotal === 'number'
        ? data.eligible_subtotal
        : Math.max(0, Number(data.subtotal || 0) - completeUtensilsAmt);

      renderOrderReceipt(completeDetails, {
        items: completeItems,
        utensils: data.utensils || [],
        pickup: {
          name: String(data.customer_name || ''),
          phone: String(data.phone || ''),
          location: String(data.delivery_location || ''),
          time: pickupTimeLabel(data.pickup_time),
          isPreorder: Boolean(data.is_preorder),
          cancelDeadline: data.cancel_deadline || null,
          notes: String(data.notes || ''),
        },
        payment: {
          foodDrinks: completeFoodAmt,
          utensils: completeUtensilsAmt,
          memberDiscount: Number(data.member_discount_amount || 0),
          pointsDiscount: Number(data.points_discount_amount || 0),
          pointsSpent: Number(data.points_spent || 0),
          total: Number(data.total_amount || 0),
        },
        rewards: {
          mode: 'complete',
          isMember: data.order_type === 'member',
          isPreorder: Boolean(data.is_preorder),
          pointsCredited: Boolean(data.points_credited),
          pointsEarned: Number(data.points_earned || 0),
          pointsSpent: Number(data.points_spent || 0),
          pointsBalanceAfter: typeof data.points_balance_after === 'number' ? data.points_balance_after : null,
        },
      });

      closeDialog(reviewDialog);
      openDialog(completeDialog);
    } catch (err) {
      console.error('Order confirmation failed:', err);
      alert('Something went wrong while showing your order confirmation. Please reload the page before ordering again.');
    } finally {
        setOrderLoading(false);
    }
  });

  // Notify user if saved cart items were removed (deactivated by admin).
  if (removedFromCart) {
    setTimeout(function () {
      alert('Please review your saved cart: prices or availability may have changed. Older meals use No Drink; remove and add a meal to choose another drink.');
    }, 1200);
  }

  saveCart();
  showMenu();
})();

// ========== Click Bubble Animation (visual only, no sound) ==========
(function () {
  var USE_IMAGE = false;

  function spawnBubbles(x, y) {
    var count = Math.floor(Math.random() * 3) + 4;

    for (var i = 0; i < count; i++) {
      var size = Math.random() * 25 + 8;
      var spreadX = (Math.random() - 0.5) * 60;
      var floatDur = (Math.random() * 1.0 + 1.0).toFixed(2);
      var swayDur = (Math.random() * 0.7 + 0.4).toFixed(2);
      var delay = (Math.random() * 0.6).toFixed(2);
      var swayAmount = (Math.random() > 0.5 ? 1 : -1) * (Math.random() * 10 + 35);
      var wrapper = document.createElement('div');
      wrapper.className = 'bubble-wrapper';
      wrapper.style.width = size + 'px';
      wrapper.style.height = size + 'px';
      wrapper.style.left = (x + spreadX - size / 2) + 'px';
      wrapper.style.top = (y - size / 2) + 'px';
      wrapper.style.animation = 'bubbleFloatUp ' + floatDur + 's ease-in ' + delay + 's forwards';

      var el = document.createElement('div');
      el.className = 'click-bubble' + (USE_IMAGE ? ' use-image' : '');
      el.style.width = size + 'px';
      el.style.height = size + 'px';
      el.style.setProperty('--sway-amount', swayAmount + 'px');
      el.style.animation = 'bubbleSway ' + swayDur + 's ease-in-out ' + delay + 's infinite alternate';

      wrapper.appendChild(el);
      document.body.appendChild(wrapper);
      wrapper.addEventListener('animationend', function () {
        this.remove();
      });
    }
  }

  // 滑鼠點擊
  document.addEventListener('click', function (e) {
    spawnBubbles(e.clientX, e.clientY);
  });

  // 手機觸控
  document.addEventListener('touchstart', function (e) {
    Array.from(e.touches).forEach(function (t) {
      spawnBubbles(t.clientX, t.clientY);
    });
  }, { passive: true });

})();


const seaweeds = document.querySelectorAll('.w3-seaweed');

let lastScrollTop = window.pageYOffset || document.documentElement.scrollTop;
let lastScrollTime = Date.now();
let currentPlaybackRate = 1.0;
let inertiaInterval = null;

window.addEventListener('scroll', function () {
  const currentScrollTop = window.pageYOffset || document.documentElement.scrollTop;
  const currentTime = Date.now();

  const deltaY = Math.abs(currentScrollTop - lastScrollTop);
  const deltaTime = currentTime - lastScrollTime;

  if (deltaTime > 0) {
    const speed = deltaY / deltaTime;

    if (inertiaInterval) {
      clearInterval(inertiaInterval);
      inertiaInterval = null;
    }

    if (speed > 0.02) {
      currentPlaybackRate = Math.min(Math.max(speed * 3.5, 0.8), 12.0);

      seaweeds.forEach(seaweed => {
        seaweed.style.animationPlayState = 'running';
        seaweed.getAnimations().forEach(anim => {
          anim.playbackRate = currentPlaybackRate;
        });
      });
    }
  }

  lastScrollTop = currentScrollTop;
  lastScrollTime = currentTime;

  clearTimeout(window.scrollStopTimer);
  window.scrollStopTimer = setTimeout(() => {
    let startTime = Date.now();
    let startRate = currentPlaybackRate;
    let duration = 2000;

    inertiaInterval = setInterval(() => {
      let elapsed = Date.now() - startTime;
      let progress = elapsed / duration;

      if (progress < 1) {
        currentPlaybackRate = startRate * (1 - progress);
        seaweeds.forEach(seaweed => {
          seaweed.getAnimations().forEach(anim => {
            anim.playbackRate = Math.max(currentPlaybackRate, 0.1);
          });
        });
      } else {

        clearInterval(inertiaInterval);
        inertiaInterval = null;
        seaweeds.forEach(seaweed => {
          seaweed.style.animationPlayState = 'paused';
        });
      }
    }, 30);
  }, 100);
});

// ========== Pufferfish ==========//
function togglePufferfish() {
  const img = document.getElementById('pufferfish');
  if (img.src.includes('pufferfish1.png')) {
    img.src = 'assets/images/pufferfish2.png';
  } else {
    img.src = 'assets/images/pufferfish1.png';
  }
}

// ========== Submarine ==========//
function toggleSubmarineLight(container) {
  container.classList.toggle('light-on');
}

// ========== Octopus ==========//
function spawnRandomInk(event) {
  const container = event.currentTarget;
  const ink = document.createElement('img');
  ink.src = 'assets/images/ink.png';
  ink.alt = 'Ink';
  ink.className = 'dynamic-ink';
  const randomX = (Math.random() - 0.5) * 155;
  const randomY = (Math.random() - 0.5) * 133;
  const randomRotate = Math.floor(Math.random() * 360);
  ink.style.left = `${50 + randomX}%`;
  ink.style.top = `${50 + randomY}%`;
  ink.style.transform = `translate(-50%, -50%) rotate(${randomRotate}deg) scale(0.6)`;
  container.appendChild(ink);
  requestAnimationFrame(() => {
    ink.classList.add('fade-in');
    ink.style.transform = `translate(-50%, -50%) rotate(${randomRotate}deg) scale(1)`;
  });
  setTimeout(() => {
    ink.classList.remove('fade-in');
    ink.style.transform = `translate(-50%, -50%) rotate(${randomRotate}deg) scale(0.6)`;
    setTimeout(() => {
      if (ink.parentNode) {
        ink.parentNode.removeChild(ink);
      }
    }, 300);
  }, 3000);
}

// ========== Fish-About ==========//
const fishLeftToRight = ['fish1.png', 'fish2.png', 'fish4.png'];
const fishRightToLeft = ['fish3.png', 'fish5.png', 'fish6.png'];

function spawnBackgroundFish() {
  const container = document.getElementById('fishContainer');
  if (!container) return;
  const fish = document.createElement('img');
  fish.className = 'bg-swimming-fish';
  const isLeftToRight = Math.random() < 0.5;
  let fishList, animationName;

  if (isLeftToRight) {
    fishList = fishLeftToRight;
    animationName = 'swimLeftToRight';
  } else {
    fishList = fishRightToLeft;
    animationName = 'swimRightToLeft';
  }
  const randomFile = fishList[Math.floor(Math.random() * fishList.length)];
  fish.src = `assets/images/${randomFile}`;
  fish.alt = 'Swimming Fish';

  const randomTop = Math.random() * 85 + 5;
  fish.style.top = `${randomTop}%`;

  const randomWidth = Math.floor(Math.random() * 35) + 40;
  fish.style.width = `${randomWidth}px`;

  const randomDuration = Math.random() * 8 + 8;
  fish.style.animation = `${animationName} ${randomDuration}s linear forwards`;

  container.appendChild(fish);

  fish.addEventListener('animationend', () => {
    fish.remove();
  });
}

setInterval(() => { if (!document.hidden) spawnBackgroundFish(); }, 4000);
spawnBackgroundFish();
spawnBackgroundFish();

// ========== Treasure ==========//
document.getElementById('treasureImg').addEventListener('click', function () {
  const wrapper = document.getElementById('treasureWrapper');

  for (let i = 0; i < 5; i++) {
    const spark = document.createElement('img');
    spark.src = 'assets/images/spark.png';
    spark.className = 'spark-img';

    const isSmallScreen = window.innerWidth <= 390;

    const size = isSmallScreen
      ? Math.floor(Math.random() * 13) + 10
      : Math.floor(Math.random() * 26) + 20;

    spark.style.width = `${size}px`;
    spark.style.height = 'auto';

    const offsetX = isSmallScreen
      ? Math.floor(Math.random() * 140) - 20
      : Math.floor(Math.random() * 240) - 80;

    const offsetY = isSmallScreen
      ? Math.floor(Math.random() * 100) - 30
      : Math.floor(Math.random() * 180) - 80;

    spark.style.left = `${offsetX}px`;
    spark.style.top = `${offsetY}px`;

    spark.style.animationDuration = `${0.3 + Math.random() * 0.5}s`;

    wrapper.appendChild(spark);

    setTimeout(() => {
      spark.remove();
    }, 5000);
  }
});

// ========== Crab ==========//
const crab = document.getElementById('crabImg');
const footer = document.querySelector('.tb-footer');

function moveCrab() {
  const footerWidth = footer.clientWidth;
  const crabWidth = crab.clientWidth;

  const minX = 10;
  const maxX = footerWidth - crabWidth - 10;
  const targetX = Math.floor(Math.random() * (maxX - minX + 1)) + minX;

  const duration = (Math.random() * 3 + 2).toFixed(2);
  crab.style.transitionDuration = `${duration}s`;
  crab.style.left = `${targetX}px`;

  const pauseTime = (Math.random() * 1 + 1) * 1000;
  setTimeout(moveCrab, duration * 1000 + pauseTime);
}
moveCrab();

// ========== Fish-Disocunt&FAQ ==========//
document.addEventListener("DOMContentLoaded", function () {
  const container = document.getElementById("contactFishContainer");
  if (!container) return;

  const leftToRightFish = ["assets/images/fish8.png", "assets/images/fish11.png"];
  const rightToLeftFish = ["assets/images/fish7.png", "assets/images/fish10.png", "assets/images/fish12.png"];

  function spawnFish() {
    const isLeftToRight = Math.random() < 0.5;
    const fishSrcs = isLeftToRight ? leftToRightFish : rightToLeftFish;

    const chosenSrc = fishSrcs[Math.floor(Math.random() * fishSrcs.length)];

    const fish = document.createElement("img");
    fish.src = chosenSrc;
    fish.className = "background-swimming-fish";
    if (!isLeftToRight) {
      fish.classList.add("fish-flip");
    }

    const randomWidth = Math.floor(Math.random() * 25) + 35;
    fish.style.width = `${randomWidth}px`;

    const containerHeight = container.clientHeight || 400;
    const randomTop = Math.floor(Math.random() * (containerHeight - 80));
    fish.style.top = `${randomTop}px`;

    const containerWidth = container.clientWidth || window.innerWidth;
    const startX = isLeftToRight ? -120 : containerWidth + 120;
    const endX = isLeftToRight ? containerWidth + 120 : -120;

    fish.style.left = `${startX}px`;
    container.appendChild(fish);

    const duration = (Math.random() * 6 + 6).toFixed(2);
    fish.style.transition = `left ${duration}s linear`;

    void fish.offsetWidth;
    fish.style.left = `${endX}px`;

    setTimeout(() => {
      fish.remove();
    }, duration * 1000);
  }

  function scheduleNextFish() {
    if (!document.hidden) spawnFish();
    const nextTime = Math.random() * 2500 + 2500;
    setTimeout(scheduleNextFish, nextTime);
  }

  setTimeout(scheduleNextFish, 1000);
});