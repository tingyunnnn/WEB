-- TideBites Phase II demo fixtures. Fictional accounts, orders and feedback.
-- Import with database/manage.ps1 -Action ImportDemo. The importer checks the target,
-- detects previous imports and conflicts, supplies demo-only hashes, and owns the transaction.
-- Use one statement per line. SQL console imports do not have the required bound parameters.

-- 1. Compute Asia/Taipei (UTC+8, no DST) clock and same-day booking availability
SET @utc_now = UTC_TIMESTAMP(), @demo_admin_hash = ?, @demo_member_hash = ?;
SET @taipei_now    = DATE_ADD(@utc_now, INTERVAL 8 HOUR);
SET @taipei_today  = DATE(@taipei_now);
SET @taipei_hour   = HOUR(@taipei_now);
SET @today_open    = CASE WHEN WEEKDAY(@taipei_today) >= 5 THEN 12 ELSE 11 END;
SET @today_close   = CASE WHEN WEEKDAY(@taipei_today) = 6 THEN 20 ELSE 21 END;
SET @same_day_h1   = GREATEST(@today_open, IF(@taipei_hour < 10, @today_open, @taipei_hour + IF(MINUTE(@taipei_now) = 0 AND SECOND(@taipei_now) = 0, 1, 2)));
SET @same_day_open = IF(@taipei_hour < 20 AND (@same_day_h1 + 1) <= @today_close, 1, 0);

-- 2. Create the fictional accounts with demo-only password hashes supplied by the importer.
INSERT INTO admins (username, password_hash) VALUES ('demo_admin', @demo_admin_hash);
INSERT INTO members (name, email, phone, password_hash) VALUES ('Mia Lin', 'mia.demo@tidebites.example', '+12025550110', @demo_member_hash);
SET @mia_id = LAST_INSERT_ID();
INSERT INTO member_points_accounts (member_id, balance) VALUES (@mia_id, 0);
SET @mia_bal = 0;
INSERT INTO members (name, email, phone, password_hash) VALUES ('Liam Chen', 'liam.demo@tidebites.example', '+12025550111', @demo_member_hash);
SET @liam_id = LAST_INSERT_ID();
INSERT INTO member_points_accounts (member_id, balance) VALUES (@liam_id, 0);
SET @liam_bal = 0;

-- 3. Insert 13 demo orders, items, utensils, and member points entries.
-- Order #01 (tb-demo-order-01)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (@mia_id, 'Mia Lin', '+12025550110', 'Student Center', '[Demo Data] Group lunch after morning lab.', DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 24 DAY), '12:00:00'), INTERVAL 8 HOUR), 0, 'completed', 854, 85, 0, 0, 7, 1, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 24 DAY), '12:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), 'tb-demo-order-01', '4fdf4838a42c2cc63567d522c288dded651b460a46eb744c0db7307a4af5296d', 864, 85, 779, 40, 10, 'member', 3, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 24 DAY), '12:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 24 DAY), '12:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE), NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 1, 'Thai Basil Pork Rice', 129, 2, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 4, 'Roasted Chicken Set Meal', 169, 2, 22, 'Fresh Milk Tea', 20, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 9, 'Mango Snow Ice', 109, 2, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'chopsticks', 'Chopsticks', 5, 2;
SET @mia_bal = @mia_bal + 7;
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @mia_id, @oid, 'earn', 7, @mia_bal, CONCAT('Earned 7 pts from Order #', @oid), DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 24 DAY), '12:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR);
UPDATE member_points_accounts SET balance = @mia_bal WHERE member_id = @mia_id;

-- Order #02 (tb-demo-order-02)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (@mia_id, 'Mia Lin', '+12025550110', 'Library Entrance', '[Demo Data] Study group dinner preorder.', DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 20 DAY), '18:00:00'), INTERVAL 8 HOUR), 1, 'completed', 945, 95, 0, 0, 8, 1, DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 20 DAY), '18:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE), 'tb-demo-order-02', 'b4090f881d0247c70807d816dea13b92858f91d7cee3e6d8834dd2de88b72362', 965, 95, 870, 40, 20, 'member', 3, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 20 DAY), '18:00:00'), INTERVAL 8 HOUR), INTERVAL 26 HOUR), DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 20 DAY), '18:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE), NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 20, 'Seafood Pasta', 189, 2, 22, 'Fresh Milk Tea', 20, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 6, 'Beef and Egg Noodles', 179, 2, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 16, 'Fresh Fruit Soufflé', 169, 1, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'spoon', 'Spoon', 5, 2;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'straw', 'Straw', 5, 2;
SET @mia_bal = @mia_bal + 8;
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @mia_id, @oid, 'earn', 8, @mia_bal, CONCAT('Earned 8 pts from completed Preorder #', @oid), DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 20 DAY), '18:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE);
UPDATE member_points_accounts SET balance = @mia_bal WHERE member_id = @mia_id;

-- Order #03 (tb-demo-order-03)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (NULL, 'Noah Wu', '+12025550112', 'Campus Main Gate', '[Demo Data] Guest pickup with standalone drinks.', DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 16 DAY), '13:00:00'), INTERVAL 8 HOUR), 0, 'completed', 387, 0, 0, 0, 0, 1, NULL, 'tb-demo-order-03', 'a8a202fc49e1700d36a5330dd19b2158826ddd306c44e7a74ce140ddbceb98ef', 392, 0, 392, 0, 5, 'none', 3, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 16 DAY), '13:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 16 DAY), '13:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE), NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 1, 'Thai Basil Pork Rice', 129, 2, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 21, 'Black Tea', 25, 2, NULL, NULL, 0, NULL;
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 10, 'Peanut Tang Yuan', 79, 1, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'chopsticks', 'Chopsticks', 5, 1;

-- Order #04 (tb-demo-order-04)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (@liam_id, 'Liam Chen', '+12025550111', 'Student Center', '[Demo Data] Warm stew and snow ice combo.', DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 13 DAY), '17:00:00'), INTERVAL 8 HOUR), 0, 'completed', 467, 47, 0, 0, 4, 1, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 13 DAY), '17:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), 'tb-demo-order-04', 'af99cb0f2e5e9705cc26ca298f491b6a567239d476d02dde75687eb9af3f3947', 472, 47, 425, 40, 5, 'member', 3, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 13 DAY), '17:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 13 DAY), '17:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE), NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 18, 'Korean Kimchi Tofu Stew', 159, 2, 22, 'Fresh Milk Tea', 20, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 9, 'Mango Snow Ice', 109, 1, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'spoon', 'Spoon', 5, 1;
SET @liam_bal = @liam_bal + 4;
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @liam_id, @oid, 'earn', 4, @liam_bal, CONCAT('Earned 4 pts from Order #', @oid), DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 13 DAY), '17:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR);
UPDATE member_points_accounts SET balance = @liam_bal WHERE member_id = @liam_id;

-- Order #05 (tb-demo-order-05)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (@mia_id, 'Mia Lin', '+12025550110', 'Library Entrance', '[Demo Data] Redeemed 10 reward points at checkout.', DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 10 DAY), '14:00:00'), INTERVAL 8 HOUR), 0, 'completed', 473, 47, 30, 10, 3, 1, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 10 DAY), '14:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), 'tb-demo-order-05', 'a6a71ea384750f870cd6704221dc2bdeb3f5021f6b35fc975a1b44ae1577ce02', 473, 77, 396, 40, 0, 'member_and_points', 3, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 10 DAY), '14:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 10 DAY), '14:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE), NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 1, 'Thai Basil Pork Rice', 129, 2, 22, 'Fresh Milk Tea', 20, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 14, 'Caramel Custard Pudding', 65, 2, NULL, NULL, 0, NULL;
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 22, 'Fresh Milk Tea', 45, 1, NULL, NULL, 0, NULL;
SET @mia_bal = @mia_bal - 10;
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @mia_id, @oid, 'redeem', -10, @mia_bal, CONCAT('Redeemed 10 pts for NT$30 off on Order #', @oid), DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 10 DAY), '14:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR);
SET @mia_bal = @mia_bal + 3;
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @mia_id, @oid, 'earn', 3, @mia_bal, CONCAT('Earned 3 pts from Order #', @oid), DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 10 DAY), '14:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR);
UPDATE member_points_accounts SET balance = @mia_bal WHERE member_id = @mia_id;

-- Order #06 (tb-demo-order-06)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (NULL, 'Chloe Tsai', '+12025550113', 'Campus Main Gate', '[Demo Data] Guest lunch order for two.', DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 7 DAY), '12:00:00'), INTERVAL 8 HOUR), 0, 'completed', 427, 0, 0, 0, 0, 1, NULL, 'tb-demo-order-06', '9c1e55d1797831cd04dbf4b8572aeac0787b8d00b17eb67ab402b31ec32d1031', 437, 0, 437, 0, 10, 'none', 3, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 7 DAY), '12:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 7 DAY), '12:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE), NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 4, 'Roasted Chicken Set Meal', 169, 1, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 11, 'Curry Omurice', 149, 1, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 9, 'Mango Snow Ice', 109, 1, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'spoon', 'Spoon', 5, 2;

-- Order #07 (tb-demo-order-07)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (@mia_id, 'Mia Lin', '+12025550110', 'Student Center', '[Demo Data] Club meeting dinner pickup.', DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 4 DAY), '18:00:00'), INTERVAL 8 HOUR), 0, 'completed', 572, 57, 0, 0, 5, 1, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 4 DAY), '18:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), 'tb-demo-order-07', '3f19231ed520713c1cdee7b3da71402a2bebb9fc2b3041cd41f79f03953aa785', 582, 57, 525, 20, 10, 'member', 3, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 4 DAY), '18:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 4 DAY), '18:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE), NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 4, 'Roasted Chicken Set Meal', 169, 1, 22, 'Fresh Milk Tea', 20, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 18, 'Korean Kimchi Tofu Stew', 159, 1, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 1, 'Thai Basil Pork Rice', 129, 1, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 17, 'Rich Chocolate Cake', 95, 1, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'chopsticks', 'Chopsticks', 5, 2;
SET @mia_bal = @mia_bal + 5;
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @mia_id, @oid, 'earn', 5, @mia_bal, CONCAT('Earned 5 pts from Order #', @oid), DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 4 DAY), '18:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR);
UPDATE member_points_accounts SET balance = @mia_bal WHERE member_id = @mia_id;

-- Order #08 (tb-demo-order-08)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (@liam_id, 'Liam Chen', '+12025550111', 'Library Entrance', '[Demo Data] Afternoon meal and dessert.', DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 2 DAY), '15:00:00'), INTERVAL 8 HOUR), 0, 'completed', 327, 33, 0, 0, 2, 1, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 2 DAY), '15:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), 'tb-demo-order-08', 'cba514d38a64699aafc4f3749dfdc3288db0a51af0b599731e199bed48772c32', 327, 33, 294, 0, 0, 'member', 3, DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 2 DAY), '15:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR), DATE_ADD(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 2 DAY), '15:00:00'), INTERVAL 8 HOUR), INTERVAL 10 MINUTE), NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 2, 'Chicken Oyakodon Bowl', 139, 1, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 9, 'Mango Snow Ice', 109, 1, NULL, NULL, 0, NULL;
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 10, 'Peanut Tang Yuan', 79, 1, NULL, NULL, 0, NULL;
SET @liam_bal = @liam_bal + 2;
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @liam_id, @oid, 'earn', 2, @liam_bal, CONCAT('Earned 2 pts from Order #', @oid), DATE_SUB(DATE_SUB(TIMESTAMP(DATE_SUB(@taipei_today, INTERVAL 2 DAY), '15:00:00'), INTERVAL 8 HOUR), INTERVAL 2 HOUR);
UPDATE member_points_accounts SET balance = @liam_bal WHERE member_id = @liam_id;

-- Order #09 (tb-demo-order-09)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (@mia_id, 'Mia Lin', '+12025550110', 'Student Center', '[Demo Data] Preorder cancelled over 24h ahead; 10 pts refunded.', DATE_SUB(TIMESTAMP(DATE_ADD(@taipei_today, INTERVAL 2 DAY), '12:00:00'), INTERVAL 8 HOUR), 1, 'cancelled', 264, 26, 30, 10, 2, 0, NULL, 'tb-demo-order-09', 'cf67fab11e5c89fb9a1222572c42e0b1d9e44d11efc596a2f5a64831c7f0fb12', 269, 56, 213, 20, 5, 'member_and_points', 3, DATE_SUB(@utc_now, INTERVAL 26 HOUR), NULL, DATE_SUB(@utc_now, INTERVAL 18 HOUR));
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 5, 'Tomato Udon Soup', 159, 1, 22, 'Fresh Milk Tea', 20, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 15, 'Boba Shaved Ice', 85, 1, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'straw', 'Straw', 5, 1;
SET @mia_bal = @mia_bal - 10;
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @mia_id, @oid, 'redeem', -10, @mia_bal, CONCAT('Redeemed 10 pts for NT$30 off on Order #', @oid), DATE_SUB(@utc_now, INTERVAL 26 HOUR);
SET @mia_bal = @mia_bal + 10;
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @mia_id, @oid, 'reversal', 10, @mia_bal, CONCAT('Refunded 10 pts from cancelled Order #', @oid), DATE_SUB(@utc_now, INTERVAL 18 HOUR);
UPDATE member_points_accounts SET balance = @mia_bal WHERE member_id = @mia_id;

-- Order #10 (tb-demo-order-10)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at) VALUES (@liam_id, 'Liam Chen', '+12025550111', 'Campus Main Gate', IF(@same_day_open = 1, '[Demo Data] Same-day pending member pickup.', '[Demo Data] Next-day pending pickup (generated after daily cutoff).'), IF(@same_day_open = 1, DATE_SUB(TIMESTAMP(@taipei_today, MAKETIME(@same_day_h1, 0, 0)), INTERVAL 8 HOUR), DATE_SUB(TIMESTAMP(DATE_ADD(@taipei_today, INTERVAL 1 DAY), '12:00:00'), INTERVAL 8 HOUR)), IF(@same_day_open = 1, 0, 1), 'placed', 238, 24, 0, 0, 2, IF(@same_day_open = 1, 1, 0), IF(@same_day_open = 1, DATE_SUB(@utc_now, INTERVAL 25 MINUTE), NULL), 'tb-demo-order-10', '48ad74b03727b59e89d117ebde65ab88bdd3362788df607815717d6756ab57c5', 243, 24, 219, 0, 5, 'member', 3, DATE_SUB(@utc_now, INTERVAL 25 MINUTE));
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 12, 'Tomato Pasta', 139, 1, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 8, 'Watermelon Snow Ice', 99, 1, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'spoon', 'Spoon', 5, 1;
SET @liam_bal = IF(@same_day_open = 1, @liam_bal + 2, @liam_bal);
INSERT INTO member_points_ledger (member_id, order_id, event_type, points_delta, balance_after, note, created_at) SELECT @liam_id, @oid, 'earn', 2, @liam_bal, CONCAT('Earned 2 pts from Order #', @oid), DATE_SUB(@utc_now, INTERVAL 25 MINUTE) WHERE @same_day_open = 1;
UPDATE member_points_accounts SET balance = @liam_bal WHERE member_id = @liam_id AND @same_day_open = 1;

-- Order #11 (tb-demo-order-11)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at) VALUES (IF(@same_day_open = 1, NULL, @liam_id), IF(@same_day_open = 1, 'Ethan Lin', 'Liam Chen'), IF(@same_day_open = 1, '+12025550114', '+12025550111'), 'Library Entrance', IF(@same_day_open = 1, '[Demo Data] Same-day pending guest pickup.', '[Demo Data] Next-day pending member pickup (guest same-day ordering closed after cutoff).'), IF(@same_day_open = 1, DATE_SUB(TIMESTAMP(@taipei_today, MAKETIME(@same_day_h1 + 1, 0, 0)), INTERVAL 8 HOUR), DATE_SUB(TIMESTAMP(DATE_ADD(@taipei_today, INTERVAL 1 DAY), '13:00:00'), INTERVAL 8 HOUR)), IF(@same_day_open = 1, 0, 1), 'placed', 174, IF(@same_day_open = 1, 0, 17), 0, 0, IF(@same_day_open = 1, 0, 1), IF(@same_day_open = 1, 1, 0), NULL, 'tb-demo-order-11', '9c40055d5f8efee11bf3ae1c41f0d44d0d23255280fd0d68566fe330780661ab', 179, IF(@same_day_open = 1, 0, 17), IF(@same_day_open = 1, 179, 162), 20, 5, IF(@same_day_open = 1, 'none', 'member'), 3, DATE_SUB(@utc_now, INTERVAL 15 MINUTE));
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 13, 'Classic Taiwanese Combo', 129, 1, 22, 'Fresh Milk Tea', 20, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 21, 'Black Tea', 25, 1, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'chopsticks', 'Chopsticks', 5, 1;

-- Order #12 (tb-demo-order-12)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (@mia_id, 'Mia Lin', '+12025550110', 'Student Center', '[Demo Data] Member future preorder (eligible for 24h cancellation).', DATE_SUB(TIMESTAMP(DATE_ADD(@taipei_today, INTERVAL 3 DAY), '12:00:00'), INTERVAL 8 HOUR), 1, 'placed', 308, 31, 0, 0, 2, 0, NULL, 'tb-demo-order-12', '2607166a89124e513f9e93bdf3535fb3ce77b4553e0de72894030d8ff97e700f', 313, 31, 282, 0, 5, 'member', 3, DATE_SUB(@utc_now, INTERVAL 3 HOUR), NULL, NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 19, 'Pork Udon Noodle Soup', 139, 1, 21, 'Black Tea', 0, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 16, 'Fresh Fruit Soufflé', 169, 1, NULL, NULL, 0, NULL;
INSERT INTO order_utensils (order_id, code, name, unit_price, quantity) SELECT @oid, 'chopsticks', 'Chopsticks', 5, 1;

-- Order #13 (tb-demo-order-13)
INSERT INTO orders (member_id, customer_name, phone, delivery_location, notes, pickup_time, is_preorder, order_status, eligible_subtotal, member_discount_amount, points_discount_amount, points_spent, points_earned, points_credited, points_credited_at, request_token, request_hash, subtotal, discount_amount, total_amount, drink_upgrade_amount, utensil_amount, discount_type, pricing_version, created_at, completed_at, cancelled_at) VALUES (@liam_id, 'Liam Chen', '+12025550111', 'Campus Main Gate', '[Demo Data] Member future preorder (points credited upon pickup).', DATE_SUB(TIMESTAMP(DATE_ADD(@taipei_today, INTERVAL 5 DAY), '18:00:00'), INTERVAL 8 HOUR), 1, 'placed', 234, 23, 0, 0, 2, 0, NULL, 'tb-demo-order-13', 'f073a2a4e4557697cb823a1d98209ec4144ed8797c1111cf29fc8df51ba122e5', 234, 23, 211, 20, 0, 'member', 3, DATE_SUB(@utc_now, INTERVAL 1 HOUR), NULL, NULL);
SET @oid = LAST_INSERT_ID();
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 7, 'Chilled Pork Noodle Bowl', 149, 1, 22, 'Fresh Milk Tea', 20, 'drink';
INSERT INTO order_items (order_id, food_item_id, food_name, unit_price, quantity, drink_food_item_id, drink_name, drink_upgrade_unit_price, drink_choice) SELECT @oid, 14, 'Caramel Custard Pudding', 65, 1, NULL, NULL, 0, NULL;

-- 4. Insert 3 demo customer feedback entries with read and unread states.
INSERT INTO feedback (member_id, name, email, category, message, is_read, read_at, request_token, request_hash, created_at) VALUES (@mia_id, 'Mia Lin', 'mia.demo@tidebites.example', 'Food Quality', 'The Thai Basil Pork Rice arrived hot and flavorful, and the Fresh Milk Tea upgrade was worth it.', 0, NULL, 'tb-demo-feedback-01', '84f0786445a3e99a999d44a2a9cc7749e4a882c9f0ca1d1daa2252bb7fd579e9', DATE_SUB(@utc_now, INTERVAL 1 DAY));
INSERT INTO feedback (member_id, name, email, category, message, is_read, read_at, request_token, request_hash, created_at) VALUES (NULL, 'Hannah Kuo', 'hannah.demo@tidebites.example', 'Website Experience', 'Pickup time selection and Pay on Pickup checkout were clear and easy to follow on mobile.', 0, NULL, 'tb-demo-feedback-02', 'a07a641d65505f7351ba6c38c69f7ac94b36cf32fd214968b35284ba6cc6eb6e', DATE_SUB(@utc_now, INTERVAL 3 DAY));
INSERT INTO feedback (member_id, name, email, category, message, is_read, read_at, request_token, request_hash, created_at) VALUES (@liam_id, 'Liam Chen', 'liam.demo@tidebites.example', 'Suggestions', 'Love the 7-day member preorder option! It would be great to add an iced oolong tea drink option in the future.', 1, DATE_SUB(@utc_now, INTERVAL 4 DAY), 'tb-demo-feedback-03', 'bf104dc392919d691671bec629bee1fc3b6cb3a918b4bb2938788797afec13dd', DATE_SUB(@utc_now, INTERVAL 5 DAY));

-- 5. Add the campaign tags to the validated seed items without overwriting existing tags.
UPDATE food_items SET promo_tag = 'Finals Special' WHERE id = 4 AND promo_tag IS NULL;
UPDATE food_items SET promo_tag = 'Seasonal Pick' WHERE id = 18 AND promo_tag IS NULL;
UPDATE food_items SET promo_tag = 'Limited Edition' WHERE id = 16 AND promo_tag IS NULL;
