-- Adds colour/storage options, gift finder tags, delivery-ready data and trade-ins (Swap)
-- to an existing SpreeMart database without touching customers or orders.
-- Run once:  mysql -uroot spreemart < database/migrations/2026-12-27-variants-gifts-swap.sql

ALTER TABLE products
    ADD COLUMN option_label VARCHAR(30)  NULL AFTER brand,      -- what the option means: Storage, Case size, Length…
    ADD COLUMN gift_for     VARCHAR(160) NULL AFTER option_label, -- gift finder tags, comma separated
    ADD COLUMN is_new       TINYINT(1) NOT NULL DEFAULT 0 AFTER is_flash;

CREATE TABLE product_variants (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id   INT UNSIGNED NOT NULL,
    colour       VARCHAR(40) NULL,
    colour_hex   CHAR(7)     NULL,
    option_value VARCHAR(40) NULL,            -- e.g. 512GB, 46mm, 22-inch
    price        INT UNSIGNED NOT NULL,       -- US cents
    old_price    INT UNSIGNED NULL,
    stock        INT UNSIGNED NOT NULL DEFAULT 0,
    image        VARCHAR(255) NULL,
    sort_order   INT NOT NULL DEFAULT 0,
    CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY uq_variant (product_id, colour, option_value)
) ENGINE=InnoDB;

ALTER TABLE order_items
    ADD COLUMN variant_id    INT UNSIGNED NULL AFTER product_id,
    ADD COLUMN variant_label VARCHAR(90)  NULL AFTER name,
    ADD CONSTRAINT fk_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL;

-- Devices we buy back, and what a like-new one with the smallest storage is worth
CREATE TABLE trade_in_models (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind            ENUM('phone','tablet','laptop','watch') NOT NULL,
    name            VARCHAR(120) NOT NULL,
    storage_options VARCHAR(120) NULL,        -- comma separated, smallest first
    base_value      INT UNSIGNED NOT NULL,    -- US cents
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    sort_order      INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE trade_ins (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    model_id     INT UNSIGNED NULL,
    model_name   VARCHAR(120) NOT NULL,       -- snapshot
    storage      VARCHAR(20)  NULL,
    device_condition ENUM('like_new','good','fair','damaged') NOT NULL,
    estimate     INT UNSIGNED NOT NULL,       -- instant quote shown to the customer
    offer        INT UNSIGNED NULL,           -- confirmed credit, set by an admin
    status       ENUM('pending','approved','applied','completed','rejected','cancelled') NOT NULL DEFAULT 'pending',
    admin_note   VARCHAR(255) NULL,
    order_id     INT UNSIGNED NULL,           -- the order the credit was used on
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tradein_user  FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_tradein_model FOREIGN KEY (model_id) REFERENCES trade_in_models(id) ON DELETE SET NULL,
    CONSTRAINT fk_tradein_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
    INDEX idx_tradein_user (user_id, status)
) ENGINE=InnoDB;

ALTER TABLE orders
    ADD COLUMN trade_in_credit INT UNSIGNED NOT NULL DEFAULT 0 AFTER delivery_fee;  -- US cents taken off the total

-- ---------------------------------------------------------------- demo data

UPDATE products SET name = 'iPhone 18 Pro Max', option_label = 'Storage', is_new = 1 WHERE slug = 'iphone-18-pro-max-256gb-orange';
UPDATE products SET name = 'iPhone 18 Pro', option_label = 'Storage', is_new = 1 WHERE slug = 'iphone-18-pro-256gb-silver';
UPDATE products SET name = 'iPad Pro 11-inch (Wi-Fi)', option_label = 'Storage', is_new = 1 WHERE slug = 'ipad-pro-11-256gb';
UPDATE products SET name = 'iPad Air 11-inch (Wi-Fi)', option_label = 'Storage' WHERE slug = 'ipad-air-11-128gb-blue';
UPDATE products SET name = 'MacBook Pro 14-inch, 16GB RAM', option_label = 'Storage', is_new = 1 WHERE slug = 'macbook-pro-14-1tb-space-black';
UPDATE products SET name = 'MacBook Air 13-inch, 16GB RAM', option_label = 'Storage' WHERE slug = 'macbook-air-13-512gb-silver';
UPDATE products SET name = 'Apple Watch Series 11 GPS', option_label = 'Case size' WHERE slug = 'apple-watch-series-11-46mm';
UPDATE products SET name = '18k Solid Gold Cuban Link Chain', option_label = 'Length' WHERE slug = 'gold-cuban-link-chain-22';
UPDATE products SET option_label = 'Ring size' WHERE slug = 'halo-diamond-engagement-ring-rose-gold';
UPDATE products SET name = 'Adjustable Chrome Dumbbell Set, 5–50 lb' WHERE id = 36;

-- Options: (product slug, colour, hex, option, price, old price, stock, image, order)
INSERT INTO product_variants (product_id, colour, colour_hex, option_value, price, old_price, stock, image, sort_order)
SELECT p.id, v.colour, v.hex, v.opt, v.price, v.old_price, v.stock, v.image, v.ord
FROM (
    SELECT 'iphone-18-pro-max-256gb-orange' slug, 'Cosmic Orange' colour, '#e8743a' hex, '256GB' opt, 129900 price, 139900 old_price, 15 stock, 'assets/img/products/iphone-18-pro-max-orange.jpg' image, 1 ord
    UNION ALL SELECT 'iphone-18-pro-max-256gb-orange', 'Cosmic Orange', '#e8743a', '512GB', 149900, 159900, 10, 'assets/img/products/iphone-18-pro-max-orange.jpg', 2
    UNION ALL SELECT 'iphone-18-pro-max-256gb-orange', 'Cosmic Orange', '#e8743a', '1TB',   169900, 179900, 8,  'assets/img/products/iphone-18-pro-max-orange.jpg', 3
    UNION ALL SELECT 'iphone-18-pro-max-256gb-orange', 'Cosmic Orange', '#e8743a', '2TB',   209900, NULL,   3,  'assets/img/products/iphone-18-pro-max-orange.jpg', 4
    UNION ALL SELECT 'iphone-18-pro-max-256gb-orange', 'Silver', '#e4e4e2', '256GB', 129900, 139900, 12, 'assets/img/products/iphone-18-pro-silver.jpg', 5
    UNION ALL SELECT 'iphone-18-pro-max-256gb-orange', 'Silver', '#e4e4e2', '512GB', 149900, 159900, 6,  'assets/img/products/iphone-18-pro-silver.jpg', 6
    UNION ALL SELECT 'iphone-18-pro-max-256gb-orange', 'Silver', '#e4e4e2', '1TB',   169900, 179900, 4,  'assets/img/products/iphone-18-pro-silver.jpg', 7
    UNION ALL SELECT 'iphone-18-pro-max-256gb-orange', 'Silver', '#e4e4e2', '2TB',   209900, NULL,   0,  'assets/img/products/iphone-18-pro-silver.jpg', 8
    UNION ALL SELECT 'iphone-18-pro-256gb-silver', 'Silver', '#e4e4e2', '256GB', 119900, NULL, 20, 'assets/img/products/iphone-18-pro-silver.jpg', 1
    UNION ALL SELECT 'iphone-18-pro-256gb-silver', 'Silver', '#e4e4e2', '512GB', 139900, NULL, 12, 'assets/img/products/iphone-18-pro-silver.jpg', 2
    UNION ALL SELECT 'iphone-18-pro-256gb-silver', 'Silver', '#e4e4e2', '1TB',   159900, NULL, 6,  'assets/img/products/iphone-18-pro-silver.jpg', 3
    UNION ALL SELECT 'iphone-18-pro-256gb-silver', 'Cosmic Orange', '#e8743a', '256GB', 119900, NULL, 10, 'assets/img/products/iphone-18-pro-max-orange.jpg', 4
    UNION ALL SELECT 'iphone-18-pro-256gb-silver', 'Cosmic Orange', '#e8743a', '512GB', 139900, NULL, 5,  'assets/img/products/iphone-18-pro-max-orange.jpg', 5
    UNION ALL SELECT 'iphone-18-pro-256gb-silver', 'Cosmic Orange', '#e8743a', '1TB',   159900, NULL, 2,  'assets/img/products/iphone-18-pro-max-orange.jpg', 6
    UNION ALL SELECT 'ipad-pro-11-256gb', 'Space Black', '#2e2e31', '256GB', 99900,  109900, 12, NULL, 1
    UNION ALL SELECT 'ipad-pro-11-256gb', 'Space Black', '#2e2e31', '512GB', 119900, 129900, 9,  NULL, 2
    UNION ALL SELECT 'ipad-pro-11-256gb', 'Space Black', '#2e2e31', '1TB',   159900, 169900, 6,  NULL, 3
    UNION ALL SELECT 'ipad-pro-11-256gb', 'Space Black', '#2e2e31', '2TB',   199900, NULL,   3,  NULL, 4
    UNION ALL SELECT 'ipad-air-11-128gb-blue', 'Blue', '#a9bfd6', '128GB', 59900,  64900, 18, NULL, 1
    UNION ALL SELECT 'ipad-air-11-128gb-blue', 'Blue', '#a9bfd6', '256GB', 69900,  74900, 14, NULL, 2
    UNION ALL SELECT 'ipad-air-11-128gb-blue', 'Blue', '#a9bfd6', '512GB', 89900,  NULL,  8,  NULL, 3
    UNION ALL SELECT 'ipad-air-11-128gb-blue', 'Blue', '#a9bfd6', '1TB',   109900, NULL,  5,  NULL, 4
    UNION ALL SELECT 'macbook-pro-14-1tb-space-black', 'Space Black', '#2e2e31', '512GB', 179900, 194900, 6, NULL, 1
    UNION ALL SELECT 'macbook-pro-14-1tb-space-black', 'Space Black', '#2e2e31', '1TB',   199900, 214900, 8, NULL, 2
    UNION ALL SELECT 'macbook-pro-14-1tb-space-black', 'Space Black', '#2e2e31', '2TB',   239900, NULL,   4, NULL, 3
    UNION ALL SELECT 'macbook-air-13-512gb-silver', 'Silver', '#e4e4e2', '256GB', 109900, NULL,   10, NULL, 1
    UNION ALL SELECT 'macbook-air-13-512gb-silver', 'Silver', '#e4e4e2', '512GB', 129900, 139900, 10, NULL, 2
    UNION ALL SELECT 'macbook-air-13-512gb-silver', 'Silver', '#e4e4e2', '1TB',   149900, 159900, 6,  NULL, 3
    UNION ALL SELECT 'apple-watch-series-11-46mm', 'Space Grey', '#56565b', '42mm', 39900, 41900, 15, NULL, 1
    UNION ALL SELECT 'apple-watch-series-11-46mm', 'Space Grey', '#56565b', '46mm', 42900, 44900, 20, NULL, 2
    UNION ALL SELECT 'gold-cuban-link-chain-22', NULL, NULL, '18-inch', 520000, NULL,   2, NULL, 1
    UNION ALL SELECT 'gold-cuban-link-chain-22', NULL, NULL, '20-inch', 570000, 635000, 2, NULL, 2
    UNION ALL SELECT 'gold-cuban-link-chain-22', NULL, NULL, '22-inch', 620000, 690000, 2, NULL, 3
    UNION ALL SELECT 'gold-cuban-link-chain-22', NULL, NULL, '24-inch', 670000, 745000, 1, NULL, 4
    UNION ALL SELECT 'halo-diamond-engagement-ring-rose-gold', NULL, NULL, '5', 895000, 1095000, 1, NULL, 1
    UNION ALL SELECT 'halo-diamond-engagement-ring-rose-gold', NULL, NULL, '6', 895000, 1095000, 2, NULL, 2
    UNION ALL SELECT 'halo-diamond-engagement-ring-rose-gold', NULL, NULL, '7', 895000, 1095000, 1, NULL, 3
    UNION ALL SELECT 'halo-diamond-engagement-ring-rose-gold', NULL, NULL, '8', 895000, 1095000, 0, NULL, 4
) v JOIN products p ON p.slug = v.slug;

-- Products with options take their "from" price, old price and total stock from them
UPDATE products p
JOIN (SELECT product_id, SUM(stock) total FROM product_variants GROUP BY product_id) s ON s.product_id = p.id
SET p.stock = s.total;
UPDATE products p
JOIN product_variants v ON v.id = (SELECT v2.id FROM product_variants v2 WHERE v2.product_id = p.id
                                   ORDER BY (v2.stock > 0) DESC, v2.price ASC, v2.sort_order LIMIT 1)
SET p.price = v.price, p.old_price = v.old_price;

-- Gift finder tags
UPDATE products SET gift_for = CASE slug
    WHEN 'iphone-18-pro-max-256gb-orange' THEN 'tech'
    WHEN 'iphone-18-pro-256gb-silver' THEN 'tech'
    WHEN 'ipad-pro-11-256gb' THEN 'tech,student'
    WHEN 'ipad-air-11-128gb-blue' THEN 'student,tech'
    WHEN 'airpods-max-silver' THEN 'tech,home'
    WHEN 'macbook-pro-14-1tb-space-black' THEN 'tech'
    WHEN 'macbook-air-13-512gb-silver' THEN 'student,tech'
    WHEN 'diamond-solitaire-bridal-set-platinum' THEN 'romantic'
    WHEN 'halo-diamond-engagement-ring-rose-gold' THEN 'romantic'
    WHEN 'pear-halo-diamond-ring-white-gold' THEN 'romantic,collector'
    WHEN 'gold-bar-1oz' THEN 'collector'
    WHEN 'gold-cuban-link-chain-22' THEN 'romantic,collector'
    WHEN 'gold-oval-pendant-necklace' THEN 'romantic'
    WHEN 'gold-chunky-link-bracelet' THEN 'romantic'
    WHEN 'rose-gold-automatic-watch-38' THEN 'collector,romantic'
    WHEN 'apple-watch-series-11-46mm' THEN 'tech,active'
    WHEN 'dual-boiler-espresso-machine' THEN 'host,home'
    WHEN 'french-door-refrigerator-28' THEN 'home'
    WHEN 'grand-cru-champagne-brut' THEN 'host,romantic'
    WHEN 'yirgacheffe-coffee-beans-1kg' THEN 'host,home'
    WHEN 'early-harvest-olive-oil-500ml' THEN 'host'
    WHEN 'belgian-truffle-collection-9' THEN 'romantic,host'
    WHEN 'playstation-5-console-1tb' THEN 'gamer'
    WHEN 'nintendo-switch-oled-neon' THEN 'gamer,student,family'
    WHEN 'xbox-wireless-controller-special' THEN 'gamer'
    WHEN 'modular-city-street-building-set' THEN 'family,collector'
    WHEN 'walnut-maple-chess-set' THEN 'home,collector'
    WHEN 'carbon-road-bike-12-speed' THEN 'active'
    WHEN 'forged-golf-club-set-12' THEN 'active'
    WHEN 'adjustable-chrome-dumbbells' THEN 'active,home'
    WHEN 'all-terrain-stroller-ruby' THEN 'family'
    WHEN 'solid-oak-convertible-crib' THEN 'family'
    WHEN 'merino-baby-booties-coral' THEN 'family'
    ELSE gift_for END;

-- What we pay for a like-new device with its smallest storage (US cents)
INSERT INTO trade_in_models (kind, name, storage_options, base_value, sort_order) VALUES
('phone',  'iPhone 17 Pro Max',        '256GB,512GB,1TB,2TB', 82000, 1),
('phone',  'iPhone 17 Pro',            '256GB,512GB,1TB',     72000, 2),
('phone',  'iPhone 17',                '256GB,512GB',         50000, 3),
('phone',  'iPhone 16 Pro Max',        '256GB,512GB,1TB',     62000, 4),
('phone',  'iPhone 16 Pro',            '128GB,256GB,512GB,1TB', 52000, 5),
('phone',  'iPhone 16',                '128GB,256GB,512GB',   38000, 6),
('phone',  'iPhone 15 Pro Max',        '256GB,512GB,1TB',     46000, 7),
('phone',  'iPhone 15 Pro',            '128GB,256GB,512GB,1TB', 38000, 8),
('phone',  'iPhone 15',                '128GB,256GB,512GB',   28000, 9),
('phone',  'iPhone 14 Pro Max',        '128GB,256GB,512GB,1TB', 32000, 10),
('phone',  'iPhone 14 Pro',            '128GB,256GB,512GB,1TB', 27000, 11),
('phone',  'iPhone 13',                '128GB,256GB,512GB',   15000, 12),
('phone',  'Samsung Galaxy S26 Ultra', '256GB,512GB,1TB',     60000, 13),
('phone',  'Samsung Galaxy S25 Ultra', '256GB,512GB,1TB',     42000, 14),
('phone',  'Samsung Galaxy Z Fold7',   '256GB,512GB,1TB',     65000, 15),
('tablet', 'iPad Pro 11-inch (M4)',    '256GB,512GB,1TB,2TB', 50000, 20),
('tablet', 'iPad Pro 13-inch (M4)',    '256GB,512GB,1TB,2TB', 62000, 21),
('tablet', 'iPad Air (M3)',            '128GB,256GB,512GB,1TB', 34000, 22),
('tablet', 'iPad (A16)',               '128GB,256GB,512GB',   18000, 23),
('laptop', 'MacBook Pro 14-inch (M4)', '512GB,1TB,2TB',       95000, 30),
('laptop', 'MacBook Pro 16-inch (M4 Pro)', '512GB,1TB,2TB',   130000, 31),
('laptop', 'MacBook Air 13-inch (M4)', '256GB,512GB,1TB',     58000, 32),
('laptop', 'MacBook Air 13-inch (M2)', '256GB,512GB,1TB',     38000, 33),
('watch',  'Apple Watch Ultra 3',      NULL,                  42000, 40),
('watch',  'Apple Watch Series 10',    NULL,                  16000, 41),
('watch',  'Apple Watch SE (2nd gen)', NULL,                  8000, 42);
