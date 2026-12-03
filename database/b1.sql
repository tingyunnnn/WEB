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
