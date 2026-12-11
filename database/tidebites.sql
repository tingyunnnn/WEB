-- TideBites PR 1 candidate contract; MySQL 8.4 LTS, UTC timestamps.
-- No DROP/TRUNCATE/UPDATE. Not a schema migration tool: see database-setup.md.
-- Seed the twenty official dishes (13 meals, 7 desserts) only when food_items is entirely empty.
-- Keep the statement separators: the CLI importer executes one statement at a time.
SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;
-- statement
SET time_zone = '+00:00';
-- statement
CREATE DATABASE IF NOT EXISTS `tidebites` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
-- statement
USE `tidebites`;
-- statement
CREATE TABLE IF NOT EXISTS food_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    category VARCHAR(20) NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    image_alt VARCHAR(500) NOT NULL,
    promo_tag VARCHAR(50) NULL DEFAULT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_food_menu (is_active, category, sort_order, id),
    CONSTRAINT chk_food_name CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_food_description CHECK (CHAR_LENGTH(TRIM(description)) > 0),
    CONSTRAINT chk_food_price CHECK (price >= 0),
    CONSTRAINT chk_food_category CHECK (category COLLATE utf8mb4_0900_as_cs IN ('meals', 'desserts', 'drinks')),
    CONSTRAINT chk_food_image CHECK (CHAR_LENGTH(TRIM(image_path)) > 0),
    CONSTRAINT chk_food_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- statement
CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_username (username),
    CONSTRAINT chk_admin_username CHECK (CHAR_LENGTH(TRIM(username)) > 0),
    CONSTRAINT chk_admin_hash CHECK (CHAR_LENGTH(password_hash) >= 60)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- statement
CREATE TABLE IF NOT EXISTS members (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(32) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_member_email (email),
    CONSTRAINT chk_member_name CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_member_email CHECK (CHAR_LENGTH(TRIM(email)) > 0),
    CONSTRAINT chk_member_phone CHECK (CHAR_LENGTH(TRIM(phone)) > 0),
    CONSTRAINT chk_member_hash CHECK (CHAR_LENGTH(password_hash) >= 60)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- statement
CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    member_id INT UNSIGNED NULL,
    customer_name VARCHAR(100) NULL,
    phone VARCHAR(32) NULL,
    delivery_location VARCHAR(255) NOT NULL,
    notes VARCHAR(500) NULL,
    pickup_time DATETIME NULL,
    is_preorder TINYINT UNSIGNED NOT NULL DEFAULT 0,
    order_status VARCHAR(20) NOT NULL DEFAULT 'placed',
    drink_upgrade_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    utensil_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    discount_type VARCHAR(32) NOT NULL DEFAULT 'legacy',
    pricing_version SMALLINT NOT NULL DEFAULT 1,
    eligible_subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
    member_discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    points_discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    points_spent INT UNSIGNED NOT NULL DEFAULT 0,
    points_earned INT UNSIGNED NOT NULL DEFAULT 0,
    points_credited TINYINT UNSIGNED NOT NULL DEFAULT 1,
    request_token VARCHAR(64) NULL,
    request_hash CHAR(64) NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    discount_amount DECIMAL(10,2) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_at DATETIME NULL DEFAULT NULL,
    completed_at DATETIME NULL DEFAULT NULL,
    no_show_at DATETIME NULL DEFAULT NULL,
    points_credited_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_request_token (request_token),
    KEY idx_orders_member (member_id, created_at, id),
    KEY idx_orders_created (created_at, id),
    KEY idx_orders_pickup (pickup_time),
    KEY idx_orders_status_pickup (order_status, pickup_time),
    CONSTRAINT fk_orders_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE SET NULL,
    CONSTRAINT chk_order_location CHECK (CHAR_LENGTH(TRIM(delivery_location)) > 0),
    CONSTRAINT chk_order_preorder CHECK (is_preorder IN (0, 1)),
    CONSTRAINT chk_order_status_p46 CHECK (order_status COLLATE utf8mb4_0900_as_cs IN ('placed', 'completed', 'cancelled', 'no_show')),
    CONSTRAINT chk_order_points_credited CHECK (points_credited IN (0, 1)),
    CONSTRAINT chk_order_subtotal CHECK (subtotal >= 0),
    CONSTRAINT chk_order_discount CHECK (discount_amount >= 0 AND discount_amount <= subtotal),
    CONSTRAINT chk_order_total CHECK (total_amount = subtotal - discount_amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- statement
CREATE TABLE IF NOT EXISTS order_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id INT UNSIGNED NOT NULL,
    food_item_id INT UNSIGNED NULL,
    food_name VARCHAR(150) NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL,
    drink_food_item_id INT UNSIGNED NULL,
    drink_name VARCHAR(150) NULL,
    drink_upgrade_unit_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    drink_choice VARCHAR(20) NULL,
    CONSTRAINT fk_order_drink FOREIGN KEY(drink_food_item_id) REFERENCES food_items(id) ON DELETE SET NULL,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    KEY idx_order_items_food (food_item_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_order_items_food FOREIGN KEY (food_item_id) REFERENCES food_items(id) ON DELETE SET NULL,
    CONSTRAINT chk_item_name CHECK (CHAR_LENGTH(TRIM(food_name)) > 0),
    CONSTRAINT chk_item_price CHECK (unit_price >= 0),
    CONSTRAINT chk_item_quantity CHECK (quantity BETWEEN 1 AND 99)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- statement
INSERT INTO food_items (id, name, description, price, category, image_path, image_alt, sort_order)
SELECT seed.id, seed.name, seed.description, seed.price, seed.category, seed.image_path, seed.image_alt, seed.sort_order
FROM (
    SELECT 1 AS id, 'Thai Basil Pork Rice' AS name, 'Savory minced pork with fragrant basil and vegetables, served over fluffy rice and topped with two sunny-side-up eggs. A hearty pick for a busy day.' AS description, 129.00 AS price, 'meals' AS category, 'assets/images/thai-basil-pork-rice.jpg' AS image_path, 'Thai basil minced pork and vegetables served with rice and two fried eggs.' AS image_alt, 1 AS sort_order
    UNION ALL
    SELECT 2, 'Chicken Oyakodon Bowl', 'A comforting rice bowl with tender chicken, egg, and sweet onions, finished with a sprinkle of green onions and sesame.', 139.00, 'meals', 'assets/images/chicken-oyakodon-bowl.jpg', 'Chicken and egg rice bowl topped with green onions, sesame, and vegetables.', 2
    UNION ALL
    SELECT 3, 'Taiwanese Fish Ball Noodle Soup', 'Springy fish balls, sliced chicken, noodles, and fresh greens in a light, savory broth. A warm bowl of comfort between classes.', 139.00, 'meals', 'assets/images/taiwanese-fish-ball-noodle-soup.jpg', 'Taiwanese noodle soup with fish balls, sliced chicken, and green vegetables.', 3
    UNION ALL
    SELECT 4, 'Roasted Chicken Set Meal', 'A golden roasted chicken leg served with steamed rice, vegetables, and tasty sides. Everything you need in one satisfying plate.', 169.00, 'meals', 'assets/images/roasted-chicken-set-meal.jpg', 'Roasted chicken leg set with rice, vegetables, and small side dishes.', 4
    UNION ALL
    SELECT 5, 'Tomato Udon Soup', 'Thick udon noodles in a tangy tomato broth with sliced meat, egg, and green onions. Bright, savory, and wonderfully comforting.', 159.00, 'meals', 'assets/images/tomato-udon-soup.jpg', 'Tomato broth udon with sliced meat, egg, green onions, and fish cake.', 5
    UNION ALL
    SELECT 6, 'Beef and Egg Noodles', 'Juicy beef slices and a sunny-side-up egg over a bowl of noodles. A filling favorite when you need an energy boost.', 179.00, 'meals', 'assets/images/beef-and-egg-noodles.jpg', 'Beef slices and a fried egg served over noodles in a dark bowl.', 6
    UNION ALL
    SELECT 7, 'Chilled Pork Noodle Bowl', 'A colorful bowl of chilled noodles with sliced pork, edamame, cucumber, lotus root, and sweet corn, finished with a savory sauce.', 149.00, 'meals', 'assets/images/chilled-pork-noodle-bowl.jpg', 'Chilled noodles topped with pork, edamame, cucumber, lotus root, and corn.', 7
    UNION ALL
    SELECT 8, 'Watermelon Snow Ice', 'Light, fluffy shaved milk ice topped with juicy watermelon cubes. A refreshing little escape on a sunny afternoon.', 99.00, 'desserts', 'assets/images/watermelon-snow-ice.jpg', 'White shaved milk ice generously topped with red watermelon cubes.', 8
    UNION ALL
    SELECT 9, 'Mango Snow Ice', 'Delicate ribbons of shaved milk ice piled high with sweet mango pieces and a fruity drizzle. Bright, tropical, and irresistible.', 109.00, 'desserts', 'assets/images/mango-snow-ice.jpg', 'A bowl of yellow shaved milk ice topped with fresh mango chunks.', 9
    UNION ALL
    SELECT 10, 'Peanut Tang Yuan', 'Soft and chewy glutinous tang yuan topped with crushed peanut powder and served in a sweet sauce. A cozy Taiwanese dessert.', 79.00, 'desserts', 'assets/images/peanut-rice-dumplings.jpg', 'White glutinous tang yuan coated with peanut powder in a dark sweet sauce.', 10
    UNION ALL    
    SELECT 11, 'Curry Omurice', 'Fluffy Japanese-style omelet folded over seasoned fried rice and generously smothered in rich, savory curry sauce. A satisfying classic that hits the spot.', 149.00, 'meals', 'assets/images/curry-omurice.jpg', 'Japanese omelet rice covered in rich curry sauce.', 11
    UNION ALL    
    SELECT 12, 'Tomato Pasta', 'Al dente spaghetti tossed in a bright, slow-simmered tomato and herb sauce, finished with a sprinkle of grated cheese. Light, tangy, and always comforting.', 139.00, 'meals', 'assets/images/tomato-pasta.jpg', 'Spaghetti in tangy tomato herb sauce topped with grated cheese.', 12
    UNION ALL    
    SELECT 13, 'Classic Taiwanese Combo', 'Braised minced pork over steamed rice, paired with a bowl of fresh, delicate fish soup and blanched seasonal greens. An authentic taste of home-style Taiwanese comfort.', 129.00, 'meals', 'assets/images/classic-taiwanese-combo.jpg', 'Taiwanese braised pork rice served with clear fish soup and blanched greens.', 13
    UNION ALL    
    SELECT 14, 'Caramel Custard Pudding', 'Silky-smooth baked egg pudding infused with vanilla and crowned with a bittersweet golden caramel glaze. Melt-in-your-mouth sweetness in every spoonful.', 65.00, 'desserts', 'assets/images/caramel-custard-pudding.jpg', 'Silky baked custard pudding topped with golden caramel sauce.', 14
    UNION ALL    
    SELECT 15, 'Boba Shaved Ice', 'Finely shaved ice topped with chewy brown sugar tapioca pearls and a drizzle of sweet condensed milk. The ultimate cool-down treat on a warm day.', 85.00, 'desserts', 'assets/images/boba-shaved-ice.jpg', 'Shaved ice dessert topped with brown sugar tapioca pearls and condensed milk.', 15
    UNION ALL    
    SELECT 16, 'Fresh Fruit Soufflé', 'Airy, cloud-like Japanese soufflé pancakes layered with lightly sweetened whipped cream and vibrant seasonal fruits. Soft, jiggly, and picture-perfect.', 169.00, 'desserts', 'assets/images/fresh-fruit-souffle.jpg', 'Fluffy Japanese soufflé pancakes topped with whipped cream and fresh seasonal fruit.', 16
    UNION ALL    
    SELECT 17, 'Rich Chocolate Cake', 'Moist, decadent dark chocolate sponge layered with velvety chocolate ganache. Deeply cocoa-rich for true chocolate lovers.', 95.00, 'desserts', 'assets/images/rich-chocolate-cake.jpg', 'Slice of dark chocolate layer cake coated in rich chocolate ganache.', 17
    UNION ALL    
    SELECT 18, 'Korean Kimchi Tofu Stew', 'Spicy, tangy fermented kimchi simmered with silky soft tofu, sliced pork, and vegetables in a bubbling broth, served with steamed rice. Bold and warming.', 159.00, 'meals', 'assets/images/korean-kimchi-tofu-stew.jpg', 'Bubbling spicy Korean kimchi stew with soft tofu, pork, and a bowl of rice.', 18
    UNION ALL    
    SELECT 19, 'Pork Udon Noodle Soup', 'Chewy, thick udon noodles and tender pork slices in a clear, savory dashi broth, topped with crisp green onions and fish cake. Simple, warm, and deeply soothing.', 139.00, 'meals', 'assets/images/pork-udon-noodle-soup.jpg', 'Thick udon noodles and sliced pork in clear broth with green onions and fish cake.', 19 
    UNION ALL    
    SELECT 20, 'Seafood Pasta', 'Al dente spaghetti loaded with plump shrimp, squid rings, and clams in a savory garlic-white wine tomato sauce. Fresh coastal flavors in every bite.', 189.00, 'meals', 'assets/images/seafood-pasta.jpg', 'Spaghetti tossed with shrimp, squid, and clams in a garlic tomato sauce.', 20
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM food_items LIMIT 1);

-- statement
CREATE TABLE IF NOT EXISTS drink_options (
 food_item_id INT UNSIGNED PRIMARY KEY,
 upgrade_price DECIMAL(10,2) NOT NULL CHECK (upgrade_price >= 0),
 is_default TINYINT NOT NULL DEFAULT 0 CHECK (is_default IN (0,1)),
 is_active TINYINT NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
 default_slot TINYINT GENERATED ALWAYS AS (CASE WHEN is_default=1 THEN 1 ELSE NULL END) STORED UNIQUE,
 FOREIGN KEY (food_item_id) REFERENCES food_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;
-- statement
CREATE TABLE IF NOT EXISTS utensils (
 code VARCHAR(32) PRIMARY KEY, name VARCHAR(150) NOT NULL,
 price DECIMAL(10,2) NOT NULL CHECK(price>=0),
 max_quantity SMALLINT NOT NULL DEFAULT 10 CHECK(max_quantity BETWEEN 0 AND 10),
 is_active TINYINT NOT NULL DEFAULT 1 CHECK(is_active IN (0,1))
) ENGINE=InnoDB;
-- statement
CREATE TABLE IF NOT EXISTS order_utensils (
 order_id INT UNSIGNED NOT NULL, code VARCHAR(32) NOT NULL,
 name VARCHAR(150) NOT NULL, unit_price DECIMAL(10,2) NOT NULL CHECK(unit_price>=0),
 quantity SMALLINT NOT NULL CHECK(quantity BETWEEN 1 AND 10),
 PRIMARY KEY(order_id,code), FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;
-- statement
CREATE TABLE IF NOT EXISTS ordering_seeds (code VARCHAR(50) PRIMARY KEY) ENGINE=InnoDB;
-- statement
CREATE TABLE IF NOT EXISTS member_points_accounts (
    member_id INT UNSIGNED NOT NULL,
    balance INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (member_id),
    CONSTRAINT fk_points_account_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE RESTRICT,
    CONSTRAINT chk_points_balance CHECK (balance >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- statement
CREATE TABLE IF NOT EXISTS member_points_ledger (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    member_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(20) NOT NULL,
    unrecovered_points INT UNSIGNED NOT NULL DEFAULT 0,
    points_delta INT NOT NULL,
    balance_after INT UNSIGNED NOT NULL,
    note VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_points_order_event (order_id, event_type),
    KEY idx_points_ledger_member (member_id, created_at, id),
    CONSTRAINT fk_points_ledger_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE RESTRICT,
    CONSTRAINT fk_points_ledger_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
    CONSTRAINT chk_points_event_type_p46 CHECK (event_type COLLATE utf8mb4_0900_as_cs IN ('earn', 'redeem', 'reversal', 'clawback')),
    CONSTRAINT chk_points_delta_p46 CHECK (
        (event_type = 'clawback' AND points_delta <= 0 AND (points_delta < 0 OR unrecovered_points > 0))
        OR (event_type <> 'clawback' AND points_delta <> 0 AND unrecovered_points = 0)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- statement
CREATE TABLE IF NOT EXISTS feedback (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    member_id INT UNSIGNED NULL,
    name VARCHAR(100) NULL,
    email VARCHAR(254) NULL,
    category VARCHAR(40) NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT NOT NULL DEFAULT 0,
    read_at DATETIME NULL DEFAULT NULL,
    request_token VARCHAR(64) NULL,
    request_hash CHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_feedback_request_token (request_token),
    KEY idx_feedback_created (created_at, id),
    KEY idx_feedback_category_read (category, is_read, created_at, id),
    KEY idx_feedback_read_created (is_read, created_at, id),
    KEY idx_feedback_member (member_id),
    CONSTRAINT fk_feedback_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE SET NULL,
    CONSTRAINT chk_feedback_name CHECK (name IS NULL OR CHAR_LENGTH(TRIM(name)) BETWEEN 1 AND 100),
    CONSTRAINT chk_feedback_email CHECK (email IS NULL OR CHAR_LENGTH(TRIM(email)) BETWEEN 3 AND 254),
    CONSTRAINT chk_feedback_category CHECK (category COLLATE utf8mb4_0900_as_cs IN ('Food Quality', 'Delivery Service', 'Website Experience', 'Suggestions', 'Others')),
    CONSTRAINT chk_feedback_message CHECK (CHAR_LENGTH(TRIM(message)) BETWEEN 1 AND 1000),
    CONSTRAINT chk_feedback_is_read CHECK (is_read IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- statement
START TRANSACTION;
-- statement
INSERT IGNORE INTO ordering_seeds(code) VALUES ('b1-black-tea');
-- statement
SET @b1_seed_new = ROW_COUNT();
-- statement
INSERT INTO food_items(name,description,price,category,image_path,image_alt)
SELECT 'Black Tea','A refreshing black tea to enjoy with your meal.',25,'drinks','assets/images/black-tea.png','A cup of black tea.' WHERE @b1_seed_new=1;
-- statement
INSERT INTO drink_options(food_item_id,upgrade_price,is_default)
SELECT LAST_INSERT_ID(),0,1 WHERE @b1_seed_new=1;
-- statement
INSERT IGNORE INTO ordering_seeds(code) VALUES ('b1-milk-tea');
-- statement
SET @b1_seed_new = ROW_COUNT();
-- statement
INSERT INTO food_items(name,description,price,category,image_path,image_alt)
SELECT 'Fresh Milk Tea','Smooth black tea with fresh milk for a comforting sip.',45,'drinks','assets/images/fresh-milk-tea.png','A cup of fresh milk tea.' WHERE @b1_seed_new=1;
-- statement
INSERT INTO drink_options(food_item_id,upgrade_price,is_default)
SELECT LAST_INSERT_ID(),20,0 WHERE @b1_seed_new=1;
-- statement
INSERT IGNORE INTO ordering_seeds(code) VALUES ('b1-chopsticks');
-- statement
SET @b1_seed_new = ROW_COUNT();
-- statement
INSERT IGNORE INTO utensils(code,name,price,max_quantity) SELECT 'chopsticks','Chopsticks',5,10 WHERE @b1_seed_new=1;
-- statement
INSERT IGNORE INTO ordering_seeds(code) VALUES ('b1-spoon');
-- statement
SET @b1_seed_new = ROW_COUNT();
-- statement
INSERT IGNORE INTO utensils(code,name,price,max_quantity) SELECT 'spoon','Spoon',5,10 WHERE @b1_seed_new=1;
-- statement
INSERT IGNORE INTO ordering_seeds(code) VALUES ('b1-straw');
-- statement
SET @b1_seed_new = ROW_COUNT();
-- statement
INSERT IGNORE INTO utensils(code,name,price,max_quantity) SELECT 'straw','Straw',5,10 WHERE @b1_seed_new=1;
-- statement
COMMIT;
