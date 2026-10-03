CREATE DATABASE IF NOT EXISTS roboshack CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE roboshack;

SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS payments, order_items, orders, cart_items, carts, products, categories, users;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(150) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL,
 role ENUM('user','admin') NOT NULL DEFAULT 'user',
 phone VARCHAR(30) NULL,
 address TEXT NULL,
 city VARCHAR(100) NULL,
 status ENUM('active','blocked') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE categories (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL UNIQUE,
 slug VARCHAR(120) NOT NULL UNIQUE,
 description TEXT NULL,
 image VARCHAR(255) NULL,
 status ENUM('active','inactive') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE products (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 category_id INT UNSIGNED NULL,
 name VARCHAR(255) NOT NULL,
 slug VARCHAR(280) NOT NULL UNIQUE,
 description TEXT NULL,
 image VARCHAR(255) NULL,
 price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
 old_price DECIMAL(10,2) NULL,
 stock INT NOT NULL DEFAULT 0,
 sku VARCHAR(100) NULL UNIQUE,
 is_featured TINYINT(1) NOT NULL DEFAULT 0,
 status ENUM('active','inactive') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id)
 ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE carts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 status ENUM('active','converted','abandoned') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_carts_user FOREIGN KEY (user_id) REFERENCES users(id)
 ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE cart_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 cart_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 1,
 price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_cart_product (cart_id, product_id),
 CONSTRAINT fk_cart_items_cart FOREIGN KEY (cart_id) REFERENCES carts(id)
 ON DELETE CASCADE ON UPDATE CASCADE,
 CONSTRAINT fk_cart_items_product FOREIGN KEY (product_id) REFERENCES products(id)
 ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE orders (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NULL,
 customer_name VARCHAR(100) NOT NULL,
 phone VARCHAR(30) NOT NULL,
 email VARCHAR(150) NOT NULL,
 address TEXT NOT NULL,
 city VARCHAR(100) NOT NULL,
 total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
 status ENUM('Pending','Processing','Confirmed','Shipped','Delivered','Cancelled')
   NOT NULL DEFAULT 'Pending',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_orders_user (user_id),
 KEY idx_orders_email (email),
 CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id)
 ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE order_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NULL,
 product_name VARCHAR(255) NOT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 1,
 price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
 subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 KEY idx_order_items_order (order_id),
 CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id)
 ON DELETE CASCADE ON UPDATE CASCADE,
 CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products(id)
 ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payments (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id INT UNSIGNED NOT NULL UNIQUE,
 payment_method ENUM('Cash on Delivery','Bank Transfer','Card','Online')
   NOT NULL DEFAULT 'Cash on Delivery',
 transaction_id VARCHAR(150) NULL UNIQUE,
 card_brand VARCHAR(20) NULL,
 card_last4 VARCHAR(4) NULL,
 amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
 status ENUM('Pending','Paid','Failed','Refunded') NOT NULL DEFAULT 'Pending',
 paid_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(id)
 ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

INSERT INTO categories (name,slug,description) VALUES
('Arduino','arduino','Arduino boards and accessories'),
('Robotics','robotics','Robotics components and kits'),
('Sensors','sensors','Electronic sensors'),
('Motors','motors','DC and servo motors'),
('Modules','modules','Electronic modules and boards');

-- Ready-to-use admin login (already hashed with a real bcrypt hash,
-- equivalent to PHP's password_hash('admin123', PASSWORD_DEFAULT)):
--   Email:    admin@roboshack.lk
--   Password: admin123
-- Change this password from a proper admin "change password" screen
-- before putting the store online for real customers.
-- NOTE: stored in `users` (with role='admin'), not a separate admins
-- table, because login.php authenticates everyone against `users`.
INSERT INTO users (name,email,password,role,status) VALUES
('Administrator','admin@roboshack.lk','$2y$10$ylE6G98B4R/tYfB0uBX2HeWPGDvfX3BVp40t0..myum75WK806Q2m','admin','active');
