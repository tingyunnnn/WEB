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
