# TideBites

**Catch a Wave of Flavor!**

TideBites is an ocean-themed campus dining website for students, featuring comforting meals and refreshing desserts. The customer site reads its menu from a MySQL database and submits real orders, and an admin Control Deck manages food items and shows incoming orders.

## Features

### Customer site (`index.html`)

- Menu loaded from the database (`api/foods/list.php`); only active items are shown, ordered by display order, with optional limited-time campaign badges (`promo_tag`) managed in Admin Food Management.
- Today's Recommendations (`api/foods/recommendations.php`, `js/recommendations.js`): deterministically selects up to 3 active meals/desserts per Asia/Taipei calendar day (never recommending inactive, deleted, or drink items), connected directly to the live dish detail and cart modal.
- Customer Feedback integration (`api/feedback/submit.php`, `js/feedback.js`): accepts guest and signed-in member submissions (optional name/email, required category and 1–1000 char message), binds authenticated `member_id` on the server, auto-fills member contact info, and enforces validation, duplicate-submission prevention, and rate limiting.
- Floating **Back to Top** button (`#back-to-top`) positioned below the floating cart with smooth scrolling and `prefers-reduced-motion` support.
- ALL / MEALS / DESSERTS / DRINKS filters and up to six dishes per page.
- Dish details, quantity selection, subtotals, campaign badges, and enlarged photos.
- A browser-local cart with quantity controls, removal, optional utensils, customer name, phone, notes, campus pickup location, and live member discount / reward points preview.
- Optional free Member System & Rewards (`api/members/*`, `js/member.js`, `css/member.css`): ocean-themed Guest / Member entry modal on Menu entry (suppressed for the browser session once Guest is chosen, never shown to signed-in members), email + password registration/login/logout, Member Center (profile, live Reward Points balance & ocean stamp card, My Rewards rules, Point History, personal order history & discount/points details), and checkout contact autofill without overwriting member profiles.
- Order review (`api/orders/quote.php`), then **Place Order** submits to `api/orders/place.php` with an idempotency `request_token`. Inside a single transaction, the server re-checks prices, recalculates member discounts and points, locks the member's points account (`FOR UPDATE`) to prevent over-redemption, saves the order and ledger entries, and returns an order number shown on the completion screen.
- Expandable FAQs, responsive navigation, and mobile menu.
- Sea-life animations and silent click bubbles (no opening screen, background music, or sound effects).

### Admin Control Deck (`admin/`)

- Sign-in with session, CSRF protection, and login throttling.
- Food Management: list, search, filter by category and status, add, edit (including image upload and optional limited-time campaign tag such as `Midterm Special`, `Finals Special`, `Limited Edition`), activate / deactivate, and delete.
- Orders: searchable, paginated order list and order detail pages (view only), clearly distinguishing **Member Order** vs **Guest Order**, historical student discounts vs new **Member 10% off** / **Points redeemed**, and reward points earned.
- Feedback: paginated feedback inbox (`admin/feedback/index.php`) displaying submission time (Asia/Taipei), category, member/guest badge, name, email, escaped message content, and read/unread status, with category/status filters and CSRF-protected Mark as Read / Mark as Unread actions.

## Requirements

- PHP 8.4 or newer with `pdo_mysql`, `fileinfo`, `mbstring`, and `session` enabled.
- MySQL 8.4 LTS or newer (not MariaDB: the schema uses MySQL 8 `utf8mb4_0900_*` collations).
- Verified on PHP 8.4.28 + MySQL 8.4.9, and on PHP 8.6.0 + MySQL 26.10.0 (Windows; all admin integration checks in `tests/run-admin-tests.py` pass).
- Internet access for external stylesheets and fonts.

Opening `index.html` directly from the file system (`file://`) does **not** work: the menu and ordering need the PHP API.

## Setup (Windows)

Run these from the project root in PowerShell. Passwords are typed into hidden prompts; never put them in command arguments or chat.

1. **Create the database, app account, and local config** (first time only):

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Install
   ```

   You will be asked for your existing MySQL root password and a new app password (16+ bytes). The connection settings are written **outside** the project, to `../tidebites-local/database.php` by default. Set `TIDEBITES_CONFIG` to use a different external path.

2. **Check the connection** (should report `PASS` and `food_count`):

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Check
   ```

3. **Create an admin account** for the Control Deck (username 3–100 characters of `A–Z a–z 0–9 . _ -`, password 12–72 bytes):

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action CreateAdmin
   ```

4. **Existing databases only — run incremental migration and grant new table permissions** (required when upgrading from an earlier schema, including B-1 drinks, drink options, and utensils). Stop the local PHP server, back up the existing database outside the repository first, then run:

   ```powershell
   mysqldump --host=127.0.0.1 --port=3306 --user=root --password --single-transaction --routines --triggers --events --no-tablespaces --result-file="..\tidebites-backup.sql" tidebites
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Migrate
   ```

   After `Migrate` reports `result: PASS`, grant least-privilege permissions on the new B-1 / B-2 / B-3 / B-4 tables to your existing app account (replace `tidebites` / `tidebites_app` if you customized them):

   ```powershell
   mysql --host=127.0.0.1 --port=3306 --user=root --password --execute="GRANT SELECT,INSERT,UPDATE,DELETE ON tidebites.drink_options TO 'tidebites_app'@'localhost'; GRANT SELECT ON tidebites.utensils TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT ON tidebites.order_utensils TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT ON tidebites.members TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT,UPDATE ON tidebites.member_points_accounts TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT ON tidebites.member_points_ledger TO 'tidebites_app'@'localhost'; GRANT SELECT,INSERT,UPDATE ON tidebites.feedback TO 'tidebites_app'@'localhost';"
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\database\manage.ps1 -Action Check
   ```

   `Migrate` is safe to repeat and preserves existing food items, admin accounts, and historical orders. Do **not** run `-Action Install` or `SOURCE database/tidebites.sql` to upgrade an existing database; fresh `-Action Install` automatically creates all B-1 / B-2 / B-3 / B-4 tables, seed data, and grants.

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

## Structure

- `index.html`: customer page content, dialogs, and resource links.
- `css/style.css`, `css/ordering.css`, `css/member.css`: layout, responsive rules, animations, ordering dialog styles (drinks and utensils), and scoped ocean-themed member modal / Member Center styles.
- `js/script.js`, `js/member.js`, `js/recommendations.js`, `js/feedback.js`: menu loading, filters, pagination, dialogs, cart (drink variants and utensils), three-step checkout, order submission, member authentication, Member Center, daily recommendations integration, feedback form integration, Back to Top, FAQ, and sea-life effects.
- `api/foods/list.php`, `api/foods/recommendations.php`: public menu and daily recommendations APIs (GET, JSON).
- `api/feedback/submit.php`: customer feedback submission API (POST, JSON; supports guest & authenticated member submissions with validation, duplicate prevention, and rate limiting).
- `api/orders/place.php`: public order API (POST, JSON; attaches verified member session, applies B-3 member discount/points atomically, enforces `request_token` idempotency).
- `api/orders/quote.php`: read-only server order pricing & rewards preview API (POST, JSON).
- `api/orders/options.php`: pickup locations, bookable pickup times, drink options, utensil options, and reward rules for the cart (GET, JSON).
- `api/members/`: member session, register, login, logout, profile, point history (`points.php`), order history, and order detail endpoints (JSON, isolated `TIDEBITES_MEMBER` session, CSRF, rate limiting).
- `config/order-options.php`, `config/ordering.php`, `config/member-auth.php`, `config/recommendations.php`, `config/feedback.php`: shared pickup rules, phone validation, drink/utensil pricing validation, member discount & points calculation engine, member auth/session/CSRF/rate-limit helpers, daily recommendation selector, feedback validator, and transactional order placement.
- `admin/`: Control Deck pages (Food Management, Orders, Feedback), shared includes, and admin CSS / JS.
- `config/database.php`: shared PDO connection; reads the external local config.
- `database/`: SQL schema and seed (`tidebites.sql`), B-1/B-2/B-3/B-4 incremental migrations (`b1.sql`, `b1-seed.sql`, `b1-migration.php`, `b2.sql`, `b2-migration.php`, `b3.sql`, `b3-migration.php`, `b4.sql`, `b4-migration.php`), and install / check / migrate / admin / test tools.
- `uploads/foods/`: images uploaded from the admin (ignored by Git).
- `assets/`: food photos, decorative images, and icons.
- `docs/`: database contract, setup, admin system, and test records.
- `router.php`, `start.bat`, `start.ps1`: local development server.

## Ordering rules

- Prices are whole NT dollars. Meals include a drink selection (`drink_options` managed in MySQL; default free Black Tea when available, paid upgrade to Fresh Milk Tea +NT$20, or `No Drink` with no price reduction). Desserts and standalone Drinks do not include an attached drink. Same meal with different drinks is stored as separate cart lines; per-food total quantity is capped at 99.
- Optional utensils (`Chopsticks`, `Spoon`, `Straw`, NT$5 each, 0–10 per item, default 0) are adjusted in **Your Cart** and shown as read-only summaries/totals in checkout and order confirmation.
- Signed-in members automatically receive **10% off** eligible food & drinks (meals, desserts, standalone drinks, and drink upgrade fees; rounded to whole NT$), earn **1 point per NT$100** spent on post-discount eligible items (floor / truncated remainder; points never expire), and may opt in to redeem **10 points for NT$30 off** once per order (combinable with the 10% member discount; requires at least 10 points before the order and post-member-discount eligible subtotal ≥ NT$30). **Utensils are excluded** from discounts, redemption, and points earning. Guests order freely without login at standard pricing. Legacy `student_discount` API parameters are rejected, while historical student orders preserve their original recorded amounts and legacy discount labels (`pricing_version = 1` vs `3`).
- The cart shows amounts as a preview; the server re-checks food, drink upgrade, and utensil availability and prices inside a transaction. If prices or options changed since the page loaded, the order is rejected (`409` / `422`) and the page reloads so the customer can review again. Inactive or deleted items cannot be ordered.
- Customer name, phone, and a pickup location are required; notes are optional (up to 500 characters). Phone numbers need 8–15 digits; spaces, hyphens, parentheses, and a leading `+` are allowed. Pickup locations (Campus Main Gate, Student Center, Library Entrance) are defined once in `config/order-options.php`.
- A pickup time is required. Times are hourly, on the hour, within the delivery hours shown in the footer (Mon–Fri 11:00–21:00, Sat 12:00–21:00, Sun 12:00–20:00; the closing hour is included). The rule uses Asia/Taipei time on the server:
  - before 10:00: any time today;
  - 10:00–19:59: today, no earlier than the current time plus one hour, rounded up to the next whole hour;
  - 20:00–20:59: orders are not accepted;
  - from 21:00: any time tomorrow.
  If the chosen time expires while the customer is reviewing, the order is rejected and the cart shows fresh times.
- Each order stores a snapshot of item names and unit prices, so order history is kept even if a dish is later edited or deleted.
- There is no payment processing, delivery tracking, order status, or student verification.

Cart contents stay in this browser when local storage is available; customer details, notes, and pickup location are not kept across reloads.

The site plays no audio; the former background music and click sounds have been removed.

## Resources and attribution

- [W3.CSS 6 stylesheet](https://www.w3schools.com/w3css/6/w3.css) and the preserved [Powered by w3.css](https://www.w3schools.com/w3css/default.asp) footer link.
- [Google Fonts](https://fonts.google.com/): Lato, the single typeface for the customer site and the admin.
- [Font Awesome 4.7](https://fontawesome.com/v4/): interface icons.
- Existing food photographs and sea-life assets are retained. Team ownership, ingredient accuracy, image cleanup, and media licensing/source verification remain review items; this project makes no new ownership or license claims.

See `docs/TideBites_Web_Content_Package.md` for content rules and open team decisions.
