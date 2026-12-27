-- SpreeMart database schema + demo data
-- Import with phpMyAdmin, or run:  php database/setup.php

CREATE DATABASE IF NOT EXISTS spreemart CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE spreemart;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS trade_ins, trade_in_models, product_variants, bank_accounts, login_attempts, order_items, orders, products, categories, users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(120) NOT NULL,
    email         VARCHAR(190) NOT NULL UNIQUE,
    phone         VARCHAR(20)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('customer','admin') NOT NULL DEFAULT 'customer',
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE categories (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(80)  NOT NULL,
    slug       VARCHAR(80)  NOT NULL UNIQUE,
    image      VARCHAR(255) NULL,
    sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE products (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id  INT UNSIGNED NULL,
    name         VARCHAR(200) NOT NULL,
    slug         VARCHAR(220) NOT NULL UNIQUE,
    brand        VARCHAR(80)  NULL,
    description  TEXT NULL,
    price        INT UNSIGNED NOT NULL,           -- US cents ($14.99 = 1499)
    old_price    INT UNSIGNED NULL,               -- shown struck-through when higher than price
    stock        INT UNSIGNED NOT NULL DEFAULT 0,
    image        VARCHAR(255) NULL,
    is_flash     TINYINT(1) NOT NULL DEFAULT 0,
    rating       DECIMAL(2,1) NOT NULL DEFAULT 0,
    rating_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_products_flash (is_flash)
) ENGINE=InnoDB;

CREATE TABLE orders (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    full_name       VARCHAR(120) NOT NULL,
    phone           VARCHAR(20)  NOT NULL,
    address         VARCHAR(255) NOT NULL,
    city            VARCHAR(80)  NOT NULL,
    state           VARCHAR(80)  NOT NULL,
    delivery_method ENUM('door','pickup') NOT NULL DEFAULT 'door',
    subtotal        INT UNSIGNED NOT NULL,       -- all money columns are US cents
    delivery_fee    INT UNSIGNED NOT NULL,
    total           INT UNSIGNED NOT NULL,
    status          ENUM('pending','processing','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
    payment_method  ENUM('card','bank_transfer') NOT NULL DEFAULT 'bank_transfer',
    payment_status  ENUM('unpaid','awaiting_confirmation','paid') NOT NULL DEFAULT 'unpaid',
    payment_reference VARCHAR(64) NULL UNIQUE,  -- latest card payment reference (Paystack)
    paid_at         TIMESTAMP NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT  -- keep sales records
) ENGINE=InnoDB;

CREATE TABLE order_items (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id   INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    name       VARCHAR(200) NOT NULL,      -- snapshot, survives product edits/deletes
    image      VARCHAR(255) NULL,
    price      INT UNSIGNED NOT NULL,
    quantity   INT UNSIGNED NOT NULL,
    CONSTRAINT fk_items_order   FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
    CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Accounts customers pay into by bank transfer; managed from Admin > Bank accounts
CREATE TABLE bank_accounts (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bank_name      VARCHAR(120) NOT NULL,
    account_name   VARCHAR(160) NOT NULL,
    account_number VARCHAR(40)  NOT NULL,
    details        VARCHAR(255) NULL,           -- e.g. SWIFT/routing code or currency
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Failed sign-ins, used to slow down password guessing (old rows are pruned automatically)
CREATE TABLE login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(190) NOT NULL,
    ip           VARCHAR(45)  NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_attempts_email (email, attempted_at),
    INDEX idx_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- demo data
-- Product photos: Unsplash (free license), see CREDITS.md. Prices are illustrative.
INSERT INTO categories (id, name, slug, image, sort_order) VALUES
(1,  'Phones & Tablets',    'phones-tablets',  'assets/img/categories/phones.jpg',     1),
(2,  'Home Appliances',     'home-appliances', 'assets/img/categories/appliances.jpg', 5),
(3,  'Groceries',           'groceries',       'assets/img/categories/groceries.jpg',  6),
(4,  'Gaming',              'gaming',          'assets/img/categories/gaming.jpg',     7),
(5,  'Toys & Games',        'toys-games',      'assets/img/categories/toys.jpg',       8),
(6,  'Sports & Fitness',    'sports-fitness',  'assets/img/categories/sports.jpg',     9),
(7,  'Baby Products',       'baby',            'assets/img/categories/baby.jpg',       10),
(8,  'Computers & Laptops', 'computing',       'assets/img/categories/computing.jpg',  2),
(9,  'Jewelry & Gold',      'jewelry-gold',    'assets/img/categories/jewelry.jpg',    3),
(10, 'Watches',             'watches',         'assets/img/categories/watches.jpg',    4);

INSERT INTO products (category_id, name, slug, brand, description, price, old_price, stock, image, is_flash, rating, rating_count) VALUES
-- Phones & Tablets
(1, 'iPhone 18 Pro Max 256GB, Cosmic Orange', 'iphone-18-pro-max-256gb-orange', 'Apple',
 'Apple''s biggest Pro display, the most advanced Pro camera system and all-day battery life, in a forged aluminium unibody. 256GB storage.',
 129900, 139900, 40, 'assets/img/products/iphone-18-pro-max-orange.jpg', 1, 4.9, 1284),
(1, 'iPhone 18 Pro 256GB, Silver', 'iphone-18-pro-256gb-silver', 'Apple',
 'Pro performance in a compact size: triple-camera system with 48MP Fusion cameras, ProMotion display and Apple Intelligence built in.',
 119900, NULL, 55, 'assets/img/products/iphone-18-pro-silver.jpg', 0, 4.8, 962),
(1, 'iPad Pro 11-inch Wi-Fi 256GB, Space Black', 'ipad-pro-11-256gb', 'Apple',
 'Impossibly thin iPad Pro with an Ultra Retina XDR display, pro-level performance and support for Apple Pencil Pro and Magic Keyboard.',
 99900, 109900, 30, 'assets/img/products/ipad-pro-11.jpg', 1, 4.8, 541),
(1, 'iPad Air 11-inch Wi-Fi 128GB, Blue', 'ipad-air-11-128gb-blue', 'Apple',
 'Serious performance in a thin and light design. Liquid Retina display, landscape front camera and all-day battery life.',
 59900, 64900, 45, 'assets/img/products/ipad-air-11.jpg', 0, 4.7, 733),
(1, 'AirPods Max, Silver', 'airpods-max-silver', 'Apple',
 'High-fidelity over-ear headphones with Active Noise Cancellation, Transparency mode and Personalised Spatial Audio.',
 54900, 59900, 25, 'assets/img/products/airpods-max.jpg', 0, 4.6, 1520),

-- Computers & Laptops
(8, 'MacBook Pro 14-inch, 16GB RAM, 1TB SSD, Space Black', 'macbook-pro-14-1tb-space-black', 'Apple',
 'Blazing pro performance, a stunning Liquid Retina XDR display and up to 24 hours of battery life. Built for creators and developers.',
 199900, 214900, 18, 'assets/img/products/macbook-pro-14.jpg', 1, 4.9, 688),
(8, 'MacBook Air 13-inch, 16GB RAM, 512GB SSD, Silver', 'macbook-air-13-512gb-silver', 'Apple',
 'Strikingly thin and fast, fanless and silent, with up to 18 hours of battery life and Apple Intelligence built in.',
 129900, 139900, 26, 'assets/img/products/macbook-air-13.jpg', 0, 4.8, 1043),

-- Jewelry & Gold
(9, '2.0 ct Diamond Solitaire Bridal Set with Crown Band, Platinum', 'diamond-solitaire-bridal-set-platinum', 'SpreeMart Atelier',
 'A 2.0 carat solitaire centre diamond (F colour, VS1 clarity) set in platinum, paired with a matching diamond crown band that sits flush against it. Supplied with an independent grading report and a velvet presentation box.',
 1249000, 1499000, 3, 'assets/img/products/diamond-bridal-set.jpg', 0, 5.0, 37),
(9, '1.5 ct Halo Diamond Engagement Ring, 18k Rose Gold', 'halo-diamond-engagement-ring-rose-gold', 'SpreeMart Atelier',
 'A 1.5 carat round centre diamond framed by a halo of pavé diamonds, on a split-shank band in warm 18k rose gold. Free resizing within 60 days.',
 895000, 1095000, 5, 'assets/img/products/halo-engagement-ring.jpg', 1, 4.9, 52),
(9, '2.2 ct Pear-Cut Halo Diamond Ring, 18k White Gold', 'pear-halo-diamond-ring-white-gold', 'SpreeMart Atelier',
 'A dramatic 2.2 carat pear-cut diamond surrounded by a double halo and a pavé band in 18k white gold. Handcrafted to order.',
 1480000, NULL, 2, 'assets/img/products/pear-halo-ring.jpg', 0, 4.9, 18),
(9, '1 oz Fine Gold Bar, 999.9 Purity', 'gold-bar-1oz', 'SpreeMart Bullion',
 'Investment-grade 1 troy ounce gold bar, 999.9 fine, individually serial-numbered and sealed in tamper-evident packaging. Price follows the gold market.',
 435000, NULL, 25, 'assets/img/products/gold-bar-1oz.jpg', 0, 4.9, 211),
(9, '18k Solid Gold Cuban Link Chain, 22-inch', 'gold-cuban-link-chain-22', 'SpreeMart Atelier',
 'Heavy hand-finished Cuban link chain in solid 18k yellow gold, 7mm wide, with a secure box clasp.',
 620000, 690000, 6, 'assets/img/products/gold-cuban-chain.jpg', 0, 4.8, 64),
(9, '18k Gold Oval Pendant Necklace', 'gold-oval-pendant-necklace', 'SpreeMart Atelier',
 'A sculptural open-oval pendant on a fine snake chain, polished to a mirror finish in 18k yellow gold. 18-inch chain.',
 185000, NULL, 12, 'assets/img/products/gold-oval-pendant.jpg', 0, 4.7, 88),
(9, '18k Gold Chunky Link Bracelet', 'gold-chunky-link-bracelet', 'SpreeMart Atelier',
 'Bold, fluid links in solid 18k yellow gold with a hidden clasp. 7.5 inches.',
 340000, 380000, 8, 'assets/img/products/gold-link-bracelet.jpg', 1, 4.8, 41),

-- Watches
(10, '18k Rose Gold Automatic Watch, 38mm', 'rose-gold-automatic-watch-38', 'SpreeMart Atelier',
 'Self-winding automatic movement in a polished 18k rose gold case, crowned with a faceted sapphire crystal that catches the light from every angle. Fluted crown, 42-hour power reserve, water resistant to 50m.',
 1450000, NULL, 3, 'assets/img/products/rose-gold-automatic-watch.jpg', 0, 4.9, 27),
(10, 'Apple Watch Series 11 GPS 46mm, Space Grey', 'apple-watch-series-11-46mm', 'Apple',
 'Advanced health and fitness tracking, an always-on Retina display and all-day battery life.',
 42900, 44900, 35, 'assets/img/products/apple-watch.jpg', 0, 4.7, 904),

-- Home Appliances
(2, 'Dual Boiler Espresso Machine, Brushed Stainless Steel', 'dual-boiler-espresso-machine', 'SpreeMart Select',
 'Café-grade dual boiler espresso machine with PID temperature control, commercial 58mm portafilter and a powerful steam wand.',
 249900, 279900, 10, 'assets/img/products/espresso-machine.jpg', 1, 4.8, 176),
(2, 'French Door Refrigerator 28 cu ft, Stainless Steel', 'french-door-refrigerator-28', 'SpreeMart Select',
 'Spacious French door fridge with an internal water dispenser, dual ice makers and fingerprint-resistant stainless finish.',
 329900, 369900, 7, 'assets/img/products/french-door-fridge.jpg', 0, 4.6, 94),

-- Groceries
(3, 'Grand Cru Champagne Brut, 750ml', 'grand-cru-champagne-brut', 'SpreeMart Cellar',
 'Fine, persistent bubbles with notes of brioche, citrus and white flowers. Made exclusively from Grand Cru vineyards. Must be 21+ to purchase.',
 18900, 21900, 40, 'assets/img/products/champagne.jpg', 1, 4.9, 203),
(3, 'Single-Origin Ethiopian Yirgacheffe Coffee Beans, 1kg', 'yirgacheffe-coffee-beans-1kg', 'SpreeMart Select',
 'Specialty-grade washed Arabica, roasted fresh to order. Bright and floral with notes of jasmine, bergamot and lemon.',
 4800, NULL, 60, 'assets/img/products/coffee-beans.jpg', 0, 4.8, 412),
(3, 'Early Harvest Extra Virgin Olive Oil, 500ml', 'early-harvest-olive-oil-500ml', 'SpreeMart Select',
 'Cold-pressed within hours of harvest from a single estate. Grassy, peppery and rich in polyphenols.',
 3600, NULL, 80, 'assets/img/products/olive-oil.jpg', 0, 4.7, 318),
(3, 'Handmade Belgian Truffle Collection, 9 pieces', 'belgian-truffle-collection-9', 'SpreeMart Select',
 'Nine hand-finished truffles with ganache and praline centres, presented in a keepsake gift box.',
 4200, 4900, 70, 'assets/img/products/truffles.jpg', 0, 4.8, 267),

-- Gaming
(4, 'PlayStation 5 Console, 1TB', 'playstation-5-console-1tb', 'Sony',
 'Lightning-fast loading with an ultra-high speed SSD, haptic feedback, adaptive triggers and 3D audio. Includes a DualSense wireless controller.',
 54999, 59999, 20, 'assets/img/products/playstation-5.jpg', 1, 4.8, 2210),
(4, 'Nintendo Switch OLED Model, Neon Blue/Red', 'nintendo-switch-oled-neon', 'Nintendo',
 'Play at home on the TV or on the go with a vibrant 7-inch OLED screen, wide adjustable stand and 64GB of storage.',
 34999, NULL, 28, 'assets/img/products/switch-oled.jpg', 0, 4.8, 1675),
(4, 'Xbox Wireless Controller, Special Edition', 'xbox-wireless-controller-special', 'Microsoft',
 'Textured grips, a hybrid D-pad and Bluetooth for gaming on console, PC and mobile.',
 6999, 7999, 60, 'assets/img/products/xbox-controller.jpg', 0, 4.7, 1830),

-- Toys & Games
(5, 'Modular City Street Building Set, 3,200 pieces', 'modular-city-street-building-set', 'SpreeMart Select',
 'An intricately detailed city street with a café, bookshop and townhouse. Ages 16+. A rewarding build that looks great on display.',
 29999, NULL, 15, 'assets/img/products/city-building-set.jpg', 0, 4.9, 356),
(5, 'Handcrafted Walnut & Maple Chess Set, Weighted Pieces', 'walnut-maple-chess-set', 'SpreeMart Atelier',
 'A 20-inch inlaid board with hand-turned, triple-weighted Staunton pieces and a felt-lined storage case.',
 38900, 42900, 9, 'assets/img/products/walnut-chess-set.jpg', 0, 4.8, 142),

-- Sports & Fitness
(6, 'Carbon Fiber Road Bike, Electronic 12-Speed Groupset', 'carbon-road-bike-12-speed', 'SpreeMart Select',
 'Lightweight full-carbon aero frame, electronic shifting, hydraulic disc brakes and carbon wheels. Ready to race.',
 499900, 549900, 4, 'assets/img/products/carbon-road-bike.jpg', 1, 4.8, 63),
(6, 'Forged Iron Golf Club Set with Stand Bag, 12 pieces', 'forged-golf-club-set-12', 'SpreeMart Select',
 'Tour-inspired forged irons, driver, fairway woods, wedges and putter with a premium stand bag.',
 189900, NULL, 6, 'assets/img/products/golf-club-set.jpg', 0, 4.7, 71),
(6, 'Adjustable Chrome Dumbbell Set, 5–50 lb', 'adjustable-chrome-dumbbells', 'SpreeMart Select',
 'Replace 10 pairs of dumbbells with one compact set. Knurled chrome handles and quick-change plates.',
 42900, 47900, 14, 'assets/img/products/chrome-dumbbells.jpg', 0, 4.6, 298),

-- Baby Products
(7, 'Premium All-Terrain Stroller, Ruby Red', 'all-terrain-stroller-ruby', 'SpreeMart Select',
 'Smooth all-wheel suspension, reversible seat, one-hand fold and a spacious underseat basket. From birth to 4 years.',
 114900, 129900, 8, 'assets/img/products/stroller.jpg', 0, 4.8, 120),
(7, 'Solid Oak Convertible Crib with Canopy', 'solid-oak-convertible-crib', 'SpreeMart Atelier',
 'Heirloom-quality solid oak crib that converts to a toddler bed. Non-toxic finish, three mattress heights, canopy included.',
 89900, NULL, 5, 'assets/img/products/oak-crib.jpg', 0, 4.7, 66),
(7, 'Hand-Knit Merino Baby Booties, Coral', 'merino-baby-booties-coral', 'SpreeMart Atelier',
 'Soft, breathable merino wool booties, hand-knit with a button strap that stays put. 0–6 months.',
 3900, NULL, 40, 'assets/img/products/merino-booties.jpg', 0, 4.9, 188);
