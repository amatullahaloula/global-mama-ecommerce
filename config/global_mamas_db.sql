-- =============================================================
-- Global Mamas e-commerce database
-- Creates the database, its tables and the starting data
-- =============================================================

DROP DATABASE IF EXISTS global_mamas_db;

CREATE DATABASE global_mamas_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE global_mamas_db;

-- needed so characters like the ones in 'kɛntɛn' save correctly
SET NAMES utf8mb4;
SET time_zone = '+00:00';


-- =============================================================
-- TABLES
-- Parent tables come first so the foreign keys can point to them
-- =============================================================

-- customers and admins
CREATE TABLE users_final (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    full_name   VARCHAR(100) NOT NULL,
    email       VARCHAR(150) NOT NULL UNIQUE,
    phone       VARCHAR(20),
    password    VARCHAR(255) NOT NULL,          -- hashed, never plain text
    role        ENUM('customer', 'admin') DEFAULT 'customer',
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- product categories
CREATE TABLE categories_final (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- items sold in the shop
CREATE TABLE products_final (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    category_id     INT,
    name            VARCHAR(150) NOT NULL,
    description     TEXT,
    price           DECIMAL(10,2) NOT NULL,
    stock_quantity  INT DEFAULT 0,
    image           VARCHAR(255),
    status          ENUM('active', 'inactive') DEFAULT 'active',
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (category_id) REFERENCES categories_final(id) ON DELETE SET NULL
);

-- delivery addresses (user_id is NULL for guest checkout)
CREATE TABLE addresses_final (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT,
    address_line  TEXT NOT NULL,
    city          VARCHAR(100) NOT NULL,
    region        VARCHAR(100),
    country       VARCHAR(100) DEFAULT 'Ghana',
    customer_name VARCHAR(100) NOT NULL,
    phone         VARCHAR(30) NOT NULL,

    FOREIGN KEY (user_id) REFERENCES users_final(id) ON DELETE CASCADE
);

-- one cart per user
CREATE TABLE carts_final (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL UNIQUE,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id) REFERENCES users_final(id) ON DELETE CASCADE
);

-- products inside a cart
CREATE TABLE cart_items_final (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    cart_id     INT NOT NULL,
    product_id  INT NOT NULL,
    quantity    INT NOT NULL DEFAULT 1,

    FOREIGN KEY (cart_id)    REFERENCES carts_final(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products_final(id)
);

-- customer orders
CREATE TABLE orders_final (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT,
    address_id      INT,
    total_amount    DECIMAL(10,2) NOT NULL,
    order_status    VARCHAR(30) NOT NULL DEFAULT 'pending',
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    customer_name   VARCHAR(100) NOT NULL,
    customer_email  VARCHAR(150) NOT NULL,
    customer_phone  VARCHAR(30) NOT NULL,

    FOREIGN KEY (user_id)    REFERENCES users_final(id),
    FOREIGN KEY (address_id) REFERENCES addresses_final(id) ON DELETE SET NULL
);

-- products inside an order
-- name and price are copied here so old orders stay correct
-- even if the product is later edited or deleted
CREATE TABLE order_items_final (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    order_id      INT NOT NULL,
    product_id    INT,
    product_name  VARCHAR(150) NOT NULL,
    quantity      INT NOT NULL,
    unit_price    DECIMAL(10,2) NOT NULL,

    FOREIGN KEY (order_id)   REFERENCES orders_final(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products_final(id) ON DELETE SET NULL
);

-- payments made for orders
CREATE TABLE payments_final (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    order_id           INT NOT NULL,
    payment_reference  VARCHAR(150) UNIQUE,
    amount             DECIMAL(10,2) NOT NULL,
    payment_method     VARCHAR(50),
    payment_status     ENUM('pending', 'successful', 'failed', 'refunded') DEFAULT 'pending',
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (order_id) REFERENCES orders_final(id)
);

-- product reviews (one review per user per product)
CREATE TABLE reviews_final (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    product_id  INT NOT NULL,
    rating      INT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment     TEXT,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE (user_id, product_id),
    FOREIGN KEY (user_id)    REFERENCES users_final(id),
    FOREIGN KEY (product_id) REFERENCES products_final(id)
);


-- =============================================================
-- DATA
-- =============================================================

INSERT INTO users_final (id, full_name, email, phone, password, role, created_at) VALUES
(1, 'aloula', 'amatullahaloula5@gmail.com', '3506664', '$2y$10$Y48odz28R8RplU4I1f5SBeKsrOZlrk8QKdX7TDUmRAN7r66yiOf1m', 'customer', '2026-11-17 21:09:52'),
(2, 'naima', 'naima.aloula@ashesi.edu.gh', '3506664', '$2y$10$aUtMTeDZmgvthiuWBu8nduXY04q8ky.WpeVwaNax0NSsuIHdfzxNW', 'admin', '2026-11-17 21:43:38'),
(3, 'mama', 'mama@gmail.com', '3506666', '$2y$10$ZA2KaSllf1kNwfHmld36a.nsueG66iHoMXjLIYhwKcuXgdx7GpF02', 'customer', '2026-12-01 22:57:17'),
(4, 'Kasim Ibrahim', 'test@test.com', '05593506664', '$2y$10$esmYfl96DMkyKd5z.6fTzetIZLzgt8Mo.LmFlyIh/GlhxOEmfWC8q', 'customer', '2026-12-01 23:18:28'),
(5, 'Na''ima Mohamet Aloula', 'vavi@gmail.com', '3506664', '$2y$10$n2wgyP.qJrq5gvDa53U6ne0/4vncAtgZD5xPNPDq2Q38StzXqXunq', 'customer', '2026-12-05 13:42:46'),
(6, 'global mama', 'gb@gmail.com', '0593506664', '$2y$10$tNUNJ5554y0t0l9L0Wt05u2mhHN1RfCm0LUx3JKg69q5cLT254jy2', 'customer', '2026-12-05 14:21:49');

INSERT INTO categories_final (id, name, description, created_at) VALUES
(1,  'Jewellery', 'Handmade jewellery and accessories', '2026-11-17 19:59:34'),
(2,  'Clothing', 'African handmade clothing and textiles', '2026-11-17 19:59:34'),
(3,  'Home Decor', 'Beautiful handmade home decorations', '2026-11-17 19:59:34'),
(4,  'Musical Instruments', '', '2026-12-01 22:36:36'),
(5,  'Footwear', '', '2026-12-01 22:36:54'),
(6,  'Traditional Textiles', '', '2026-12-01 22:37:07'),
(7,  'Kitchen & Food Preparation Tools', '', '2026-12-01 22:37:20'),
(8,  'Dining, Serving & Utility Vessels', '', '2026-12-01 22:37:33'),
(9,  'Planters', '', '2026-12-01 22:37:52'),
(10, 'Bags', '', '2026-12-01 22:40:43'),
(11, 'market take out', '', '2026-12-01 22:44:39');

INSERT INTO products_final (id, category_id, name, description, price, stock_quantity, image, status, created_at) VALUES
(2, 1, 'Handmade Beaded Bracelet', 'Colourful handmade bracelet.', 65.00, 14, 'https://images.unsplash.com/photo-1573408301185-9146fe634ad0?w=600', 'active', '2026-11-17 19:59:34'),
(6, 2, 'African Handmade Bag', 'Stylish handmade fabric bag.', 135.00, 14, 'https://images.unsplash.com/photo-1590874103328-eac38a683ce7?w=600', 'active', '2026-11-17 19:59:34'),
(8, 3, 'Ghanaian hamper basket', 'Hamper baskets are one of Ghana’s most beloved gifting traditions', 200.00, 20, 'assets/images/products/d50cb5e718dfc64c8c0a4581c27f7061.png', 'active', '2026-11-30 18:33:17'),
(9, 4, 'Wooden crafts', 'In Ghana, crafts are not just for beautification alone, they send message.', 100.00, 5, 'assets/images/products/39bfd7e2b943bba49ec8a16e6aa91e34.png', 'active', '2026-11-30 18:35:04'),
(10, 3, 'BOBO', 'FOR GIFT', 45.00, 0, 'assets/images/products/3a9e960824e2cf7e4879a1e89b118174.png', 'active', '2026-11-30 18:39:38'),
(11, 4, 'Obonu', 'used across social gatherings, festivals, and traditional music ensembles.', 250.00, 23, 'assets/images/products/94687fd807f908fa1c570ac36a2dd3fa.png', 'active', '2026-11-30 18:45:51'),
(12, 5, 'Ahenema', 'Originally royal leather sandals worn by kings, queen mothers, and chiefs, they are now worn widely at festivals, weddings, funerals, and formal occasions.', 50.00, 45, 'assets/images/products/87b4ae82d34d8912d62cb9458fcf045a.png', 'active', '2026-11-30 18:47:53'),
(13, 5, 'Ahenema', 'Originally royal leather sandals worn by kings, queen mothers, and chiefs, they are now worn widely at festivals, weddings, funerals, and formal occasions.', 59.75, 20, 'assets/images/products/db1dd63baf66914fe499e1862ef4ee75.png', 'active', '2026-11-30 18:49:10'),
(14, 6, 'Nwentoma', 'It is one of Africa''s most iconic textiles, recognized worldwide for its vibrant colors and intricate geometric patterns.', 400.00, 50, 'assets/images/products/acd3a134be24764136e3f685a9353d0d.png', 'active', '2026-11-30 18:51:02'),
(15, 7, 'Asanka', 'In Ghana, the traditional tool used for grinding vegetables (such as tomatoes, onions, and chili peppers), spices, and herbs', 89.00, 6, 'assets/images/products/3f9f7449d22d41bb85c336e1007ff314.png', 'active', '2026-11-30 18:54:09'),
(16, 7, 'Ayowa', 'The traditional Ghanaian earthenware eating and serving dish made from fired clay', 20.00, 45, 'assets/images/products/2e806c9557236a7a5f0ab06d9ef71f60.png', 'active', '2026-11-30 19:01:14'),
(17, 1, 'nkapo', 'traditional bracelets reflect local craftsmanship—blending natural materials, handwork, and cultural identity.', 10.00, 100, 'assets/images/products/7fb7073d7f0c2c988a127125af69f937.png', 'active', '2026-11-30 19:03:17'),
(18, 8, 'bowls', 'Kitchen stuff', 34.00, 50, 'assets/images/products/2e1aa9fd6a6955bdfa69c2eb654a1add.png', 'active', '2026-11-30 19:04:39'),
(19, 11, 'kɛntɛn', 'The classic traditional Ghanaian market bag is the Bolga basket', 34.89, 56, 'assets/images/products/fbbf8916fa991f7261764766a6e7ff51.png', 'active', '2026-11-30 19:07:22'),
(20, 9, 'kuku', 'traditional clay craftsmanship continues through local potters working with natural clay.', 17.00, 43, 'assets/images/products/1f228609e392f5214cdc698ca20c8c7f.png', 'active', '2026-11-30 19:09:50'),
(21, 10, 'Bag', 'In Ghanaian markets, woven baskets like these have long been staples of daily shopping and trade—even as plastic bags and modern totes became more common over time.', 34.00, 7, 'assets/images/products/d377f7680aec82be4fb4f0e6764051ed.png', 'active', '2026-11-30 19:14:16');

INSERT INTO addresses_final (id, user_id, address_line, city, region, country, customer_name, phone) VALUES
(1,  NULL, '1 One University Avee', 'Berokuso', 'est', 'Ghana', 'aloula', '3506664'),
(2,  1, '1 One University Avee', 'Berokuso', 'est', 'Ghana', 'aloula', '3506664'),
(3,  1, '1 One University Avee', 'Berokuso', 'est', 'Ghana', 'aloula', '3506664'),
(4,  NULL, '1 One University Avee', 'Berokuso', 'est', 'Ghana', 'aloula', '3506664'),
(5,  1, '1 One University Avee', 'Berokuso', 'est', 'Ghana', 'aloula', '3506664'),
(6,  NULL, '1 One University Avee', 'Berokuso', 'est', 'Ghana', 'aloula', '3506664'),
(7,  1, '1 One University Avee', 'Berokuso', '', 'Ghana', 'Na''ima Mohamet Aloula', '3506664'),
(8,  1, '1 One University Avee', 'Berokuso', '', 'Ghana', 'Na''ima Mohamet Aloula', '3506664'),
(9,  1, '1 One University Avee', 'Berokuso', '', 'Ghana', 'Na''ima Mohamet Aloula', '3506664'),
(10, 1, '1 One University Avee', 'Berokuso', '', 'Ghana', 'Na''ima Mohamet Aloula', '3506664'),
(11, 4, '1 One University Avee', 'Berokuso', 'Eastern', 'Ghana', 'kasim ibrahim', '05593506664'),
(12, 6, '1 One University Avee', 'Berokuso', 'Eastern', 'Ghana', 'Na''ima Mohamet Aloula', '3506664');

INSERT INTO orders_final (id, user_id, address_id, total_amount, order_status, created_at, customer_name, customer_email, customer_phone) VALUES
(1,  NULL, 1,    65.00,  'confirmed',  '2026-11-17 20:55:05', 'aloula', 'amatullahaloula5@gmail.com', '3506664'),
(2,  1,    NULL, 34.00,  'pending',    '2026-11-18 15:56:03', 'aloula', 'amatullahaloula5@gmail.com', '3506664'),
(3,  1,    NULL, 34.00,  'pending',    '2026-11-18 15:58:08', 'aloula', 'amatullahaloula5@gmail.com', '3506664'),
(4,  NULL, NULL, 180.00, 'pending',    '2026-11-18 15:59:34', 'aloula', 'amatullahaloula5@gmail.com', '3506664'),
(5,  1,    NULL, 34.00,  'confirmed',  '2026-11-18 18:39:11', 'aloula', 'amatullahaloula5@gmail.com', '3506664'),
(6,  NULL, NULL, 34.00,  'pending',    '2026-11-18 22:02:56', 'aloula', 'amatullahaloula5@gmail.com', '3506664'),
(7,  1,    7,    34.00,  'delivered',  '2026-11-30 15:50:35', 'Na''ima Mohamet Aloula', 'naima.aloula@ashesi.edu.gh', '3506664'),
(8,  1,    8,    102.00, 'pending',    '2026-11-30 19:21:49', 'Na''ima Mohamet Aloula', 'naima.aloula@ashesi.edu.gh', '3506664'),
(9,  1,    9,    34.00,  'pending',    '2026-12-01 21:48:40', 'Na''ima Mohamet Aloula', 'naima.aloula@ashesi.edu.gh', '3506664'),
(10, 1,    10,   34.00,  'cancelled',  '2026-12-01 22:14:25', 'Na''ima Mohamet Aloula', 'naima.aloula@ashesi.edu.gh', '3506664'),
(11, 4,    11,   342.00, 'confirmed',  '2026-12-01 23:21:52', 'kasim ibrahim', 'test@test.com', '05593506664'),
(12, 6,    12,   140.89, 'processing', '2026-12-05 14:44:00', 'Na''ima Mohamet Aloula', 'naima.aloula@ashesi.edu.gh', '3506664');

INSERT INTO order_items_final (id, order_id, product_id, product_name, quantity, unit_price) VALUES
(1,  1,  2,    'Handmade Beaded Bracelet', 1, 65.00),
(2,  2,  NULL, 'azara', 1, 34.00),
(3,  3,  NULL, 'azara', 1, 34.00),
(4,  4,  NULL, 'African Print Fabric', 1, 180.00),
(5,  5,  NULL, 'azara', 1, 34.00),
(6,  6,  NULL, 'azara', 1, 34.00),
(7,  7,  NULL, 'azara', 1, 34.00),
(8,  8,  18,   'bowls', 3, 34.00),
(9,  9,  21,   'Bag', 1, 34.00),
(10, 10, 21,   'Bag', 1, 34.00),
(11, 11, 2,    'Handmade Beaded Bracelet', 5, 65.00),
(12, 11, 20,   'kuku', 1, 17.00),
(13, 12, 15,   'Asanka', 1, 89.00),
(14, 12, 19,   'kɛntɛn', 1, 34.89),
(15, 12, 20,   'kuku', 1, 17.00);

INSERT INTO payments_final (id, order_id, payment_reference, amount, payment_method, payment_status, created_at) VALUES
(1,  1,  'COD-1-4bc349f8',         65.00,  'Cash on Delivery', 'pending',    '2026-11-17 20:55:05'),
(2,  2,  'COD-2-4f3abb13',         34.00,  'Cash on Delivery', 'pending',    '2026-11-18 15:56:03'),
(3,  3,  'COD-3-d0cb9787',         34.00,  'Cash on Delivery', 'pending',    '2026-11-18 15:58:08'),
(4,  4,  'COD-4-3dfe3aa5',         180.00, 'Cash on Delivery', 'pending',    '2026-11-18 15:59:34'),
(5,  5,  'COD-5-44e73ee0',         34.00,  'Cash on Delivery', 'pending',    '2026-11-18 18:39:11'),
(6,  6,  'COD-6-f8b0cbc6',         34.00,  'Cash on Delivery', 'pending',    '2026-11-18 22:02:56'),
(7,  7,  'COD-7-2b4ecd18',         34.00,  'Cash on Delivery', 'pending',    '2026-11-30 15:50:35'),
(8,  8,  'COD-8-5bbd59ab',         102.00, 'Cash on Delivery', 'pending',    '2026-11-30 19:21:49'),
(9,  9,  'COD-9-27946954',         34.00,  'Cash on Delivery', 'pending',    '2026-12-01 21:48:40'),
(10, 10, 'COD-10-c28538c1',        34.00,  'Cash on Delivery', 'pending',    '2026-12-01 22:14:25'),
(11, 11, 'COD-11-a4524754',        342.00, 'Cash on Delivery', 'pending',    '2026-12-01 23:21:52'),
(12, 12, 'GM-12-24d9b9985e165ba8', 140.89, 'Paystack',         'successful', '2026-12-05 14:44:00');
