# TideBites

**Catch a Wave of Flavor!**

TideBites is an ocean-themed campus dining website for students, featuring comforting meals and refreshing desserts. The customer site reads its menu from a MySQL database and submits real orders, and an admin Control Deck manages food items and shows incoming orders.

## Features

### Customer site (`index.html`)

- Menu loaded from the database (`api/foods/list.php`); only active items are shown (3-column desktop / 2-column tablet / 1-column mobile RWD grid, 4:3 cover photo cards, all categories use ascending `sort_order`, then ascending item ID, up to 6 dishes per page), with optional limited-time campaign badges (`promo_tag`) managed in Admin Food Management and official drink photography (`assets/images/black-tea.png`, `assets/images/fresh-milk-tea.png`).
- **Featured Dishes** (`api/foods/recommendations.php`, `config/recommendations.php`, `js/recommendations.js`): hybrid recommendation engine combining 30-day completed pickup order quantities (`orders.order_status = 'completed'`, `orders.completed_at`) with deterministic Asia/Taipei daily rotation — selecting up to 3 unique active non-drink items (**Popular Pick** top-selling meal, **Sweet Favorite** top-selling dessert, and **Daily Pick** daily-rotated meal), automatically falling back to daily rotation with neutral **Daily Pick** badges when a category has no qualifying 30-day sales; clicking any card (**Order Now**) opens the live dish detail modal.
- Customer Feedback integration (`api/feedback/submit.php`, `js/feedback.js`): accepts guest and signed-in member submissions (optional name/email, required category and 1–1000 char message), binds authenticated `member_id` on the server, auto-fills member contact info, and enforces validation, duplicate-submission prevention, and rate limiting.
- Floating **Back to Top** button (`#back-to-top`) positioned below the floating cart with smooth scrolling and `prefers-reduced-motion` support.
- ALL / MEALS / DESSERTS / DRINKS filters, dish details, quantity selection, meal drink selector, subtotals, campaign badges, and full-size click-to-enlarge photo lightbox.
- Browser-local cart and 3-step checkout with quantity controls, removal, optional utensils, customer name, phone, notes, campus pickup location, split **Pickup Date** + **Pickup Time** selectors, live member discount / reward points preview, **Pay on Pickup** payment notice, and structured 4-section receipt layout in Order Summary and Order Complete.
- Optional free Member System & Rewards (`api/members/*`, `js/member.js`, `css/member.css`): ocean-themed Guest / Member entry modal on Menu entry (suppressed for the browser session once Guest is chosen, never shown to signed-in members), email + password registration/login/logout, checkout contact autofill without overwriting member profiles, and a Member Center with **Profile & Rewards** (profile, live points balance, ocean stamp card, collapsible **Rewards Rules**, and **Point History**) and **My Orders** (order history, status badges, advance preorder tracking, and self-service cancellation at least 24 hours before pickup). The Membership Rewards section highlights **Advance Booking** up to 7 days ahead.
- Order review (`api/orders/quote.php`), then **Place Order** submits to `api/orders/place.php` with an idempotency `request_token`. Inside a single transaction, the server re-checks prices, pickup date/time eligibility, member discounts, and points, locks the member's points account (`FOR UPDATE`) to prevent over-redemption, saves the order and ledger entries, and returns an order number shown on the completion screen.
- Expandable FAQs (including payment on pickup and reservation cancellation policies), responsive Sidebar navigation (`MENU / FEATURED / ABOUT US / REWARDS / FAQ`) with active section indicator bar, TideBites favicon, and mobile drawer menu.
- Pure-CSS swimming ocean fish & sea-life animations with `prefers-reduced-motion` support and silent click bubbles (no opening screen, background music, or sound effects).

### Admin Control Deck (`admin/`)

- Sign-in with session, CSRF protection, and login throttling.
- Food Management: list, search, filter by category and status, add, edit (including image upload and optional limited-time campaign tag such as `Midterm Special`, `Finals Special`, `Limited Edition`), activate / deactivate, and delete. The **Order** column supports drag-and-drop and keyboard reordering (Alt + Up/Down). The customer menu follows the saved order and displays active items.
- Members: read-only management with search by name or email and expandable member information, order history, and point history.
- Orders: searchable, paginated order list and order detail pages with status filters (`All / Active / Active Preorders / Completed / Cancelled / No Show`), clearly distinguishing **Member Order** vs **Guest Order**, **Advance Preorder**, **Completed**, and prominent **`Cancelled · Do not prepare`** warnings, plus CSRF-protected **Confirm Pickup Completed** (`admin/orders/complete.php`) to manually confirm pickup and credit pending preorder points once. For a Placed order whose scheduled pickup time has passed, **Mark as No Show** keeps the order in history, refunds redeemed points and recovers awarded points up to the available balance. It records any unrecovered amount. No Show is final and is excluded from active, completed, and popular-dish sales counts.
- Feedback: paginated feedback inbox (`admin/feedback/index.php`) displaying submission time (Asia/Taipei), category, member/guest badge, name, email, escaped message content, and read/unread status, with category/status filters and CSRF-protected Mark as Read / Mark as Unread actions.

## Requirements

- PHP 8.4 or newer with `pdo_mysql`, `fileinfo`, `mbstring`, and `session` enabled.
- MySQL 8.4 LTS or newer (not MariaDB: the schema uses MySQL 8 `utf8mb4_0900_*` collations).
- Verified on PHP 8.4.28 + MySQL 8.4.13 (Windows; fresh install, `database/manage.php test` 76/76 checks, and full isolated B-5.4 regression & RWD acceptance checks pass).
- Internet access for external stylesheets and fonts.

Opening `index.html` directly from the file system (`file://`) does **not** work: the menu and ordering need the PHP API.

## Setup (Windows)

Run these from the project root in PowerShell. Passwords are typed into hidden prompts; never put them in command arguments or chat.

1. **Create the database, app account, and local config** (first time only):

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Install
   ```

   You will be asked for your existing MySQL root password and a new app password (16+ bytes). The connection settings are written **outside** the project, to `../tidebites-local/database.php` by default. Set `TIDEBITES_CONFIG` to use a different external path. Fresh `-Action Install` automatically creates all B-1 ～ B-5 tables, 22 seed items (including official Black Tea and Fresh Milk Tea photos), and least-privilege grants.

2. **Check the connection** (should report `PASS` and `food_count: 22`):

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Check
   ```

3. **Create an admin account** for the Control Deck (username 3–100 characters of `A–Z a–z 0–9 . _ -`, password 12–72 bytes):

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action CreateAdmin
   ```

4. **Existing databases only — run incremental migration and verify permissions** (required when upgrading from an earlier schema through B-1 ～ B-5). Stop the local PHP server, back up the existing database outside the repository first, then run:

   ```powershell
   mysqldump --host=127.0.0.1 --port=3306 --user=root --password --single-transaction --routines --triggers --events --no-tablespaces --result-file="..\tidebites-backup.sql" tidebites
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Migrate
   ```

   `Migrate` runs B-1 ～ B-5 and P46 incremental upgrades idempotently, upgrades placeholder drink images (`assets/images/icon.png`) to the official drink photos without overwriting admin custom uploads, and automatically applies the least-privilege column-level `UPDATE` grant on `orders` to your app account (`tidebites_app@localhost` by default). If upgrading from before B-4, ensure B-1 ～ B-4 table grants are also applied, then verify with `Check`:

   ```powershell
   mysql --host=127.0.0.1 --port=3306 --user=root --password --execute="GRANT SELECT,INSERT,UPDATE,DELETE ON tidebites.drink_options TO 'tidebites_app'@'localhost'; GRANT SELECT ON tidebites.utensils TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT ON tidebites.order_utensils TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT ON tidebites.members TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT,UPDATE ON tidebites.member_points_accounts TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT,UPDATE ON tidebites.member_points_ledger TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT,UPDATE ON tidebites.feedback TO 'tidebites_app'@'localhost'; GRANT UPDATE (order_status,cancelled_at,completed_at,points_credited,points_credited_at,no_show_at) ON tidebites.orders TO 'tidebites_app'@'localhost';"
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Check
   ```

   **P46 upgrade:** Run `-Action Migrate` before opening the updated site against any existing database. Use its actual `-Port`, `-Database` and `-AppUser` if they differ from the defaults. Existing `ImportDemo` data and the optional import workflow remain compatible.

   `Migrate` is safe to repeat and preserves existing food items, admin accounts, and historical orders. Do **not** run `-Action Install` or `SOURCE database/tidebites.sql` to upgrade an existing database.

See `docs/database-setup.md` for details, troubleshooting, and macOS / Linux notes.

## Run

Double-click `start.bat`, or run:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\start.ps1
```

It starts the PHP built-in server on `127.0.0.1:8000` with `router.php` and prints:

- Website: `http://127.0.0.1:8000/index.html`
- Admin: `http://127.0.0.1:8000/admin/login.php`

Use `-Port <number>` for another port, or `-Php '<full path to php.exe>'` if PHP is not on PATH. Press Ctrl+C to stop.

Always start the server with `router.php`; it blocks internal folders (`config/`, `database/`, `docs/`, `tests/`, `admin/includes/`). The PHP built-in server is for local development only. `.htaccess` provides equivalent rules for Apache but has not been tested on a real deployment.

## Demo Data (optional)

Pull the version containing `database/demo-data.sql` and open PowerShell in the project folder. Use your usual local MySQL (port 3306) and website (port 8000).

1. **First-time setup only:** run `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Install`. Enter your local MySQL root password and choose a new app password when prompted. The installer loads the 22 menu items. `ImportDemo` will create the demo logins.
2. **Import the demo records:** stop the website if it is running, then run the command below. The importer checks the local website database and shows its target in the result. `imported` means the data was added. `already_imported` means the previous import was kept with its original dates and any later activity.

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action ImportDemo
   ```

3. **Start the website:** double-click `start.bat`. Open the [customer site](http://127.0.0.1:8000/index.html) or the [admin login](http://127.0.0.1:8000/admin/login.php).

| Demo login | Username or email | Demo-only password |
| --- | --- | --- |
| Admin | `demo_admin` | `TideBitesDemoAdmin26!` |
| Member | `mia.demo@tidebites.example` | `TideBitesDemoMember26!` |
| Member | `liam.demo@tidebites.example` | `TideBitesDemoMember26!` |

The import is opt-in and preserves existing accounts, orders and points. If the importer reports an outdated schema, follow the migration steps above. If it reports a conflict with the menu, tags, logins or a partial demo import, keep your existing database and run the following in a **new PowerShell window** to use a separate database on the same MySQL server. Close that window after the demo to return to your usual configuration.

```powershell
$env:TIDEBITES_CONFIG = Join-Path (Get-Location).Path '..\tidebites-local\demo-shared.php'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Install -Database tidebitesdemoshared -AppUser tidebites_demo_shared
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action ImportDemo -Database tidebitesdemoshared
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\start.ps1
```

**Recording:** pickup hours are Mon–Fri 11:00–21:00, Sat 12:00–21:00, and Sun 12:00–20:00 (Taipei time). Guests can choose only available same-day slots. From 10:00, slots need at least one hour of lead time, and same-day booking stops when the last slot is gone. Members can book up to seven days ahead and cancel a placed order at least 24 hours before pickup. Try the guest checkout earlier in the day. Use a member login to demonstrate advance booking after the same-day cutoff. Demo dates are set on first import, so use a fresh demo database if upcoming sample orders have passed or the sample sales have aged out of the 30-day recommendation window.

## Structure

- `index.html`: customer page content, dialogs, and resource links.
- `css/style.css`, `css/ordering.css`, `css/member.css`: layout, responsive rules, ocean fish animations, ordering dialog styles (drinks, utensils, 4-section receipt, Pay on Pickup notes), and scoped ocean-themed member modal / Member Center styles.
- `js/script.js`, `js/member.js`, `js/recommendations.js`, `js/feedback.js`: menu loading, filters, pagination, dialogs, cart (drink variants and utensils), three-step checkout (cascading Pickup Date / Pickup Time), order submission, member authentication, Member Center (with order cancellation and collapsible Rewards Rules), daily recommendations integration, feedback form integration, Back to Top, FAQ, and sea-life effects.
- `api/foods/list.php`, `api/foods/recommendations.php`: public menu and daily recommendations APIs (GET, JSON).
- `api/feedback/submit.php`: customer feedback submission API (POST, JSON; supports guest & authenticated member submissions with validation, duplicate prevention, and rate limiting).
- `api/orders/place.php`: public order API (POST, JSON; attaches verified member session, enforces guest same-day vs member 7-day preorder rules, applies B-3/P21 member discount/points atomically, enforces `request_token` idempotency).
- `api/orders/quote.php`: read-only server order pricing & rewards preview API (POST, JSON).
- `api/orders/options.php`: pickup locations, session-aware bookable pickup dates/times, drink options, utensil options, and reward rules for the cart (GET, JSON).
- `api/members/`: member session, register, login, logout, profile, point history (`points.php`), order history, order detail, and self-service order cancellation (`order-cancel.php`) endpoints (JSON, isolated `TIDEBITES_MEMBER` session, CSRF, rate limiting).
- `config/order-options.php`, `config/ordering.php`, `config/member-auth.php`, `config/recommendations.php`, `config/feedback.php`: shared Asia/Taipei pickup & 24-hour cancellation rules, phone validation, drink/utensil pricing validation, member discount & points calculation engine, transactional order cancellation & admin pickup completion, member auth/session/CSRF/rate-limit helpers, daily recommendation selector, and feedback validator.
- `admin/`: Control Deck pages (Food Management with drag-and-drop `foods/reorder.php`, Orders including `orders/complete.php`, read-only Members `members/index.php`, Feedback), shared includes, and admin CSS / JS.
- `config/database.php`: shared PDO connection; reads the external local config.
- `database/`: SQL schema and seed (`tidebites.sql`), B-1 ～ B-5 incremental migrations (`b1.sql`, `b1-seed.sql`, `b1-migration.php`, `b2.sql`, `b2-migration.php`, `b3.sql`, `b3-migration.php`, `b4.sql`, `b4-migration.php`, `b5-migration.php`), seed expectation fixture (`seed-fixture.php`), and install / check / migrate / admin / test tools.
- `uploads/foods/`: images uploaded from the admin (ignored by Git).
- `assets/`: food and drink photos (`black-tea.png`, `fresh-milk-tea.png`, etc.), decorative images, and icons.
- `docs/`: database contract, setup, admin system, and test records.
- `router.php`, `start.bat`, `start.ps1`: local development server.

## Ordering rules

- **Payment Method (`Pay on Pickup`)**: All orders are paid in person at the selected campus pickup location. No online payment is collected when placing an order.
- **Meals, Drinks & Utensils**: Prices are whole NT dollars. Meals include a drink selection (`drink_options` managed in MySQL; default free Black Tea NT$25 standalone / +NT$0 with meal, paid upgrade to Fresh Milk Tea NT$45 standalone / +NT$20 with meal, or `No Drink` with no price reduction). Desserts and standalone Drinks do not include an attached drink. Same meal with different drinks is stored as separate cart lines; per-food total quantity is capped at 99. Optional utensils (`Chopsticks`, `Spoon`, `Straw`, NT$5 each, 0–10 per item, default 0) are adjusted in **Your Cart** and shown as read-only summaries/totals in checkout and order confirmation.
- **Member Discounts & Reward Points**: Signed-in members automatically receive **10% off** eligible food & drinks (meals, desserts, standalone drinks, and drink upgrade fees; rounded to whole NT$), earn **1 point per NT$100** spent on post-discount eligible items (floor / truncated remainder; points never expire), and may opt in to redeem **10 points for NT$30 off** once per order (combinable with the 10% member discount; requires at least 10 points before the order and post-member-discount eligible subtotal ≥ NT$30). **Utensils are excluded** from discounts, redemption, and points earning. Guests order freely without login at standard pricing. Legacy `student_discount` API parameters are rejected, while historical student orders preserve their original recorded amounts and legacy discount labels (`pricing_version = 1` vs `3`).
- **Pickup Dates & Times (`Asia/Taipei`)**: A pickup date and hourly pickup time are required within delivery hours (Mon–Fri 11:00–21:00, Sat 12:00–21:00, Sun 12:00–20:00; the closing hour is included; same-day slots require at least 1 hour lead time and stop accepting new same-day orders after 20:00 Mon–Sat / 19:00 Sun):
  - **Guests**: may book **same-day available slots only** (future dates are rejected by both UI and PHP API with `422 MEMBER_PREORDER_REQUIRED`).
  - **Signed-in Members**: may book **today through today + 7 days inclusive** (dates beyond +7 days are rejected with `422 PICKUP_DATE_OUT_OF_RANGE`).
  If a chosen slot expires while reviewing, the order is rejected and fresh slots are loaded.
- **Advance Preorder Cancellation & Points Rules**:
  - Same-day member orders credit earned points immediately upon placement (`points_credited = 1`).
  - Advance preorder member orders (`is_preorder = 1`) record expected `points_earned` with `points_credited = 0` (deferred until an admin manually confirms pickup); any redeemed `points_spent` are deducted immediately.
  - Members may cancel their own `placed` orders via Member Center **at least 24 hours before pickup time** (`now <= pickup_time - 24h`, Asia/Taipei). Cancelled orders keep full history (never deleted), appear as **`Cancelled · Do not prepare`** in Admin, never credit pending `points_earned`, and atomically refund any redeemed `points_spent` via a `reversal` ledger entry (protected against double-cancellation and double-refund).
  - **Admin Manual Pickup Confirmation**: Orders are never auto-completed when pickup time passes. An admin confirms pickup in the Control Deck (`admin/orders/complete.php`), which atomically marks the order `completed` and credits any pending preorder `points_earned` exactly once (idempotent; cancelled orders cannot be completed).
- **Authoritative Server Validation & Snapshots**: The cart shows amounts as a preview; the server re-checks food, drink upgrade, utensil, date/time, and points availability inside a transaction. Inactive or deleted items cannot be ordered. Each order stores a snapshot of item names and unit prices, so order history is preserved even if a dish is later edited or deleted.
- Customer name, phone, and a pickup location are required; notes are optional (up to 500 characters). Phone numbers need 8–15 digits; spaces, hyphens, parentheses, and a leading `+` are allowed. Pickup locations (Campus Main Gate, Student Center, Library Entrance) are defined once in `config/order-options.php`.

Cart contents stay in this browser when local storage is available; customer details, notes, and pickup location are not kept across reloads.

The site plays no audio; the former background music and click sounds have been removed.

## Resources and attribution

- [W3.CSS 6 stylesheet](https://www.w3schools.com/w3css/6/w3.css) and the preserved [Powered by w3.css](https://www.w3schools.com/w3css/default.asp) footer link.
- [Google Fonts](https://fonts.google.com/): **Quicksand** (headings) and **Nunito** (body text) for both the customer site and Admin Control Deck.
- [Font Awesome 4.7](https://fontawesome.com/v4/): interface icons.
- Existing food/drink photographs and sea-life assets are retained. Team ownership, ingredient accuracy, image cleanup, and media licensing/source verification remain review items; this project makes no new ownership or license claims.

See `docs/TideBites_Web_Content_Package.md` for content rules and open team decisions.
