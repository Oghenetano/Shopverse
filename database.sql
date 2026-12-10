-- =====================================================================
-- ShopVerse - database.sql
-- MySQL 5.7+ / MariaDB 10.3+  |  utf8mb4Xshopverseshopverseshopverseshopverseshopverseshopverseshopverseshopverse
--
-- LOCAL (XAMPP):  phpMyAdmin > New > create database `shopverse`
--                 (collation utf8mb4_unicode_ci) > Import this file.
-- cPANEL:         create the DB + user in "MySQL Databases", open it in
--                 phpMyAdmin, then Import this file (it does NOT create the DB).
--
-- Demo logins (CHANGE THESE BEFORE GOING LIVE):
--   Admin : admin@shopverse.ng   / Admin@12345
--   Users : chiamaka@example.com, tunde@example.com, aisha@example.com
--           password for all three: Test@1234
-- =====================================================================
-- CREATE DATABASE IF NOT EXISTS `shopverse` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE `shopverse`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';

DROP TABLE IF EXISTS `mail_log`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `order_status_history`;
DROP TABLE IF EXISTS `reviews`;
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `cart_items`;
DROP TABLE IF EXISTS `wishlist`;
DROP TABLE IF EXISTS `product_images`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `addresses`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `admins`;
DROP TABLE IF EXISTS `shipping_zones`;
DROP TABLE IF EXISTS `promo_codes`;
DROP TABLE IF EXISTS `newsletter_subscribers`;
DROP TABLE IF EXISTS `contact_messages`;

-- ---------------------------------------------------------------
-- STRUCTURE
-- ---------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `first_name` VARCHAR(60) NOT NULL,
  `last_name` VARCHAR(60) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `welcome_code` VARCHAR(20) DEFAULT NULL,
  `reset_token` VARCHAR(100) DEFAULT NULL,
  `reset_expires` DATETIME DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_reset` (`reset_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `addresses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `address_line` VARCHAR(255) NOT NULL,
  `city` VARCHAR(100) NOT NULL,
  `state` VARCHAR(60) NOT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_addr_user` (`user_id`),
  CONSTRAINT `fk_addr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('superadmin','manager','support') NOT NULL DEFAULT 'manager',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admin_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_id` INT UNSIGNED DEFAULT NULL COMMENT 'NULL = top-level category',
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(120) NOT NULL,
  `icon` VARCHAR(50) DEFAULT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cat_slug` (`slug`),
  KEY `idx_cat_parent` (`parent_id`),
  CONSTRAINT `fk_cat_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `subcategory_id` INT UNSIGNED DEFAULT NULL,
  `name` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(220) NOT NULL,
  `brand` VARCHAR(100) DEFAULT NULL,
  `description` TEXT,
  `specifications` TEXT COMMENT 'JSON object of key/value pairs',
  `price` DECIMAL(12,2) NOT NULL COMMENT 'Naira',
  `old_price` DECIMAL(12,2) DEFAULT NULL,
  `discount_percent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `stock` INT NOT NULL DEFAULT 0,
  `weight_kg` DECIMAL(6,2) NOT NULL DEFAULT 0.50,
  `rating_avg` DECIMAL(2,1) NOT NULL DEFAULT 0.0,
  `rating_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `sizes` VARCHAR(255) DEFAULT NULL COMMENT 'comma-separated',
  `colors` VARCHAR(255) DEFAULT NULL COMMENT 'comma-separated',
  `is_flash_sale` TINYINT(1) NOT NULL DEFAULT 0,
  `flash_sale_ends` DATETIME DEFAULT NULL,
  `is_best_seller` TINYINT(1) NOT NULL DEFAULT 0,
  `is_new` TINYINT(1) NOT NULL DEFAULT 0,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `sold_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_prod_slug` (`slug`),
  KEY `idx_prod_cat` (`category_id`),
  KEY `idx_prod_sub` (`subcategory_id`),
  KEY `idx_prod_price` (`price`),
  KEY `idx_prod_flags` (`is_flash_sale`,`is_best_seller`,`is_new`),
  FULLTEXT KEY `ft_prod_search` (`name`,`brand`,`description`),
  CONSTRAINT `fk_prod_cat` FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`),
  CONSTRAINT `fk_prod_sub` FOREIGN KEY (`subcategory_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_images` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `image_path` VARCHAR(255) NOT NULL,
  `alt_text` VARCHAR(200) DEFAULT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_img_prod` (`product_id`),
  CONSTRAINT `fk_img_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `shipping_zones` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `zone_name` VARCHAR(100) NOT NULL,
  `zone_code` CHAR(1) NOT NULL,
  `states` TEXT NOT NULL COMMENT 'comma-separated state names',
  `base_fee` DECIMAL(10,2) NOT NULL,
  `fee_per_kg` DECIMAL(10,2) NOT NULL,
  `estimated_days` VARCHAR(20) NOT NULL COMMENT 'e.g. 2-3',
  `est_days_min` TINYINT UNSIGNED NOT NULL,
  `est_days_max` TINYINT UNSIGNED NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_zone_code` (`zone_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `promo_codes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `type` ENUM('percent','fixed') NOT NULL,
  `value` DECIMAL(10,2) NOT NULL,
  `min_order` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `max_discount` DECIMAL(12,2) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `description` VARCHAR(200) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_promo_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_number` VARCHAR(20) NOT NULL COMMENT 'e.g. SV-2026-10001',
  `user_id` INT UNSIGNED DEFAULT NULL,
  `customer_name` VARCHAR(120) NOT NULL,
  `customer_email` VARCHAR(150) NOT NULL,
  `customer_phone` VARCHAR(20) NOT NULL,
  `shipping_address` VARCHAR(255) NOT NULL,
  `shipping_city` VARCHAR(100) NOT NULL,
  `shipping_state` VARCHAR(60) NOT NULL,
  `delivery_zone` CHAR(1) DEFAULT NULL,
  `estimated_delivery` VARCHAR(40) DEFAULT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  `shipping_fee` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `discount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `cod_fee` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `total` DECIMAL(12,2) NOT NULL,
  `total_weight_kg` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `promo_code` VARCHAR(30) DEFAULT NULL,
  `payment_method` ENUM('paystack','flutterwave','bank_transfer','cod') NOT NULL,
  `paystack_reference` VARCHAR(100) DEFAULT NULL,
  `payment_status` ENUM('pending','success','failed','abandoned') NOT NULL DEFAULT 'pending',
  `status` ENUM('pending','processing','shipped','delivered','cancelled','abandoned') NOT NULL DEFAULT 'pending',
  `notes` TEXT,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_order_number` (`order_number`),
  KEY `idx_order_user` (`user_id`),
  KEY `idx_order_status` (`status`),
  KEY `idx_order_ref` (`paystack_reference`),
  CONSTRAINT `fk_order_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED DEFAULT NULL,
  `product_name` VARCHAR(200) NOT NULL,
  `product_image` VARCHAR(255) DEFAULT NULL,
  `size` VARCHAR(30) DEFAULT NULL,
  `color` VARCHAR(30) DEFAULT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `unit_price` DECIMAL(12,2) NOT NULL,
  `line_total` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item_order` (`order_id`),
  KEY `idx_item_prod` (`product_id`),
  CONSTRAINT `fk_item_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_item_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_status_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(20) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hist_order` (`order_id`),
  CONSTRAINT `fk_hist_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `reference` VARCHAR(100) NOT NULL,
  `gateway` ENUM('paystack','flutterwave') NOT NULL DEFAULT 'paystack',
  `amount_kobo` BIGINT UNSIGNED NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'NGN',
  `status` ENUM('pending','success','failed','abandoned') NOT NULL DEFAULT 'pending',
  `gateway_response` VARCHAR(255) DEFAULT NULL,
  `channel` VARCHAR(30) DEFAULT NULL,
  `paid_at` DATETIME DEFAULT NULL,
  `raw_response` MEDIUMTEXT,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pay_ref` (`reference`),
  KEY `idx_pay_order` (`order_id`),
  CONSTRAINT `fk_pay_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED NOT NULL COMMENT 'verified purchase link',
  `rating` TINYINT UNSIGNED NOT NULL,
  `title` VARCHAR(120) DEFAULT NULL,
  `comment` TEXT,
  `is_approved` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_review_user_prod` (`product_id`,`user_id`),
  KEY `idx_rev_order` (`order_id`),
  CONSTRAINT `fk_rev_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rev_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rev_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `wishlist` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_wish` (`user_id`,`product_id`),
  CONSTRAINT `fk_wish_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wish_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cart_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `session_id` VARCHAR(64) DEFAULT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `size` VARCHAR(30) DEFAULT NULL,
  `color` VARCHAR(30) DEFAULT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `reminder_sent` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'abandoned-cart email flag',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cart_user` (`user_id`),
  KEY `idx_cart_session` (`session_id`),
  CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cart_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `newsletter_subscribers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(150) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `subscribed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_news_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `contact_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `subject` VARCHAR(200) NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `mail_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `recipient` VARCHAR(150) NOT NULL,
  `subject` VARCHAR(255) NOT NULL,
  `template` VARCHAR(50) DEFAULT NULL,
  `order_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('sent','failed') NOT NULL,
  `error_message` TEXT,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mail_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- SEED DATA
-- ---------------------------------------------------------------

-- Admin & users
INSERT INTO `admins` (`id`, `name`, `email`, `password_hash`, `role`, `is_active`) VALUES
(1, 'ShopVerse Admin', 'admin@shopverse.ng', '$2y$10$It33Ca/BBuCrtLPOkUYZ5e0OWKuMbYk0bTs3iNi80h7USnzleeb.W', 'superadmin', 1);
INSERT INTO `users` (`id`, `first_name`, `last_name`, `email`, `phone`, `password_hash`, `welcome_code`, `is_active`) VALUES
(1, 'Chiamaka', 'Okafor', 'chiamaka@example.com', '08031234567', '$2y$10$ayGiNnnxq8zRGSZlGNRorOcXvcqlK43nQJjx6ulvIayo.yhvF0hQu', 'WELCOME10', 1),
(2, 'Tunde', 'Adeyemi', 'tunde@example.com', '08052345678', '$2y$10$q9fWzwDg4nZKReAK31xqXexa6jgv6rqV59HXzXJCO/cNSC51IPyuW', 'WELCOME20', 1),
(3, 'Aisha', 'Bello', 'aisha@example.com', '08063456789', '$2y$10$DrSppNRkZfaYJk3GJ7Thr.OHJvbj/omQjVATVvPHC5niYFH6bqnqq', 'WELCOME30', 1);
INSERT INTO `addresses` (`id`, `user_id`, `full_name`, `phone`, `address_line`, `city`, `state`, `is_default`) VALUES
(1, 1, 'Chiamaka Okafor', '08031234567', '12 Admiralty Way, Lekki Phase 1', 'Lekki', 'Lagos', 1),
(2, 2, 'Tunde Adeyemi', '08052345678', '5 Ring Road, Ede', 'Ede', 'Osun', 1),
(3, 3, 'Aisha Bello', '08063456789', '22 Zaria Road', 'Kano', 'Kano', 1);

-- Categories (ids 1-8 top level, 9+ subcategories)
INSERT INTO `categories` (`id`, `parent_id`, `name`, `slug`, `icon`, `description`, `image`, `sort_order`, `is_active`) VALUES
(1, NULL, 'Clothes', 'clothes', 'fa-shirt', 'Shirts, jeans, hoodies and everyday wear', 'assets/images/categories/clothes.jpg', 1, 1),
(2, NULL, 'Shoes', 'shoes', 'fa-shoe-prints', 'Sneakers, loafers, heels and sports shoes', 'assets/images/categories/shoes.jpg', 2, 1),
(3, NULL, 'Watches', 'watches', 'fa-clock', 'Analog, digital and smartwatches', 'assets/images/categories/watches.jpg', 3, 1),
(4, NULL, 'Caps', 'caps', 'fa-hat-cowboy', 'Snapbacks, fitted caps and bucket hats', 'assets/images/categories/caps.jpg', 4, 1),
(5, NULL, 'Jerseys', 'jerseys', 'fa-futbol', 'Club, national team and basketball jerseys', 'assets/images/categories/jerseys.jpg', 5, 1),
(6, NULL, 'Phone Accessories', 'phone-accessories', 'fa-mobile-screen', 'Cases, chargers, earbuds, power banks, protectors', 'assets/images/categories/phone-accessories.jpg', 6, 1),
(7, NULL, 'Bags', 'bags', 'fa-bag-shopping', 'Backpacks, handbags, crossbody and laptop bags', 'assets/images/categories/bags.jpg', 7, 1),
(8, NULL, 'Glasses', 'glasses', 'fa-glasses', 'Sunglasses, blue-light and fashion frames', 'assets/images/categories/glasses.jpg', 8, 1),
(9, 1, 'Shirts', 'shirts', NULL, NULL, NULL, 1, 1),
(10, 1, 'Jeans', 'jeans', NULL, NULL, NULL, 2, 1),
(11, 1, 'Hoodies', 'hoodies', NULL, NULL, NULL, 3, 1),
(12, 2, 'Sneakers', 'sneakers', NULL, NULL, NULL, 1, 1),
(13, 2, 'Loafers', 'loafers', NULL, NULL, NULL, 2, 1),
(14, 2, 'Heels', 'heels', NULL, NULL, NULL, 3, 1),
(15, 2, 'Sports Shoes', 'sports-shoes', NULL, NULL, NULL, 4, 1),
(16, 3, 'Analog', 'analog', NULL, NULL, NULL, 1, 1),
(17, 3, 'Digital', 'digital', NULL, NULL, NULL, 2, 1),
(18, 3, 'Smartwatches', 'smartwatches', NULL, NULL, NULL, 3, 1),
(19, 4, 'Snapbacks', 'snapbacks', NULL, NULL, NULL, 1, 1),
(20, 4, 'Fitted', 'fitted', NULL, NULL, NULL, 2, 1),
(21, 4, 'Bucket Hats', 'bucket-hats', NULL, NULL, NULL, 3, 1),
(22, 5, 'Club', 'club', NULL, NULL, NULL, 1, 1),
(23, 5, 'National Team', 'national-team', NULL, NULL, NULL, 2, 1),
(24, 5, 'Basketball', 'basketball', NULL, NULL, NULL, 3, 1),
(25, 6, 'Cases', 'cases', NULL, NULL, NULL, 1, 1),
(26, 6, 'Chargers', 'chargers', NULL, NULL, NULL, 2, 1),
(27, 6, 'Earbuds', 'earbuds', NULL, NULL, NULL, 3, 1),
(28, 6, 'Power Banks', 'power-banks', NULL, NULL, NULL, 4, 1),
(29, 6, 'Screen Protectors', 'screen-protectors', NULL, NULL, NULL, 5, 1),
(30, 7, 'Backpacks', 'backpacks', NULL, NULL, NULL, 1, 1),
(31, 7, 'Handbags', 'handbags', NULL, NULL, NULL, 2, 1),
(32, 7, 'Crossbody', 'crossbody', NULL, NULL, NULL, 3, 1),
(33, 7, 'Laptop Bags', 'laptop-bags', NULL, NULL, NULL, 4, 1),
(34, 8, 'Sunglasses', 'sunglasses', NULL, NULL, NULL, 1, 1),
(35, 8, 'Blue-Light', 'blue-light', NULL, NULL, NULL, 2, 1),
(36, 8, 'Fashion Frames', 'fashion-frames', NULL, NULL, NULL, 3, 1);

-- Products (48)
INSERT INTO `products` (`id`, `category_id`, `subcategory_id`, `name`, `slug`, `brand`, `description`, `specifications`, `price`, `old_price`, `discount_percent`, `stock`, `weight_kg`, `rating_avg`, `rating_count`, `sizes`, `colors`, `is_flash_sale`, `flash_sale_ends`, `is_best_seller`, `is_new`, `is_featured`, `sold_count`, `is_active`) VALUES
(1, 1, 9, 'Classic Oxford Button-Down Shirt', 'classic-oxford-button-down-shirt', 'UrbanThread', 'Crisp cotton Oxford shirt that works for the office and the weekend.', '{"Material": "Cotton blend", "Fit": "Regular / Slim", "Sleeve": "As described", "Care": "Machine wash cold", "Brand": "UrbanThread", "Weight": "0.3 kg"}', 9500, 12500, 24, 80, 0.3, 4.5, 49, 'S,M,L,XL,XXL', 'White,Sky Blue,Navy', 0, NULL, 1, 0, 1, 73, 1),
(2, 1, 9, 'Slim Fit Linen Shirt', 'slim-fit-linen-shirt', 'LagosLine', 'Breathable linen shirt made for hot days and relaxed evenings.', '{"Material": "Cotton blend", "Fit": "Regular / Slim", "Sleeve": "As described", "Care": "Machine wash cold", "Brand": "LagosLine", "Weight": "0.3 kg"}', 11000, 14000, 21, 55, 0.3, 4.0, 86, 'S,M,L,XL,XXL', 'White,Sky Blue,Navy', 0, NULL, 0, 1, 0, 126, 1),
(3, 1, 9, 'Printed Ankara Short-Sleeve Shirt', 'printed-ankara-short-sleeve-shirt', 'Ankara Avenue', 'Bold Ankara print with a modern cut, made to stand out.', '{"Material": "Cotton blend", "Fit": "Regular / Slim", "Sleeve": "As described", "Care": "Machine wash cold", "Brand": "Ankara Avenue", "Weight": "0.3 kg"}', 8500, 11000, 23, 70, 0.3, 4.7, 123, 'S,M,L,XL,XXL', 'White,Sky Blue,Navy', 1, DATE_ADD(NOW(), INTERVAL 60 HOUR), 0, 0, 0, 179, 1),
(4, 1, 10, 'Slim Stretch Denim Jeans', 'slim-stretch-denim-jeans', 'DenimHaus', 'Comfortable stretch denim with a clean slim fit and durable stitching.', '{"Material": "Stretch denim", "Fit": "Slim", "Closure": "Zip & button", "Care": "Wash inside out", "Brand": "DenimHaus", "Weight": "0.7 kg"}', 18500, 24000, 23, 90, 0.7, 4.2, 160, '30,32,34,36,38', 'Blue,Black', 0, NULL, 1, 0, 0, 232, 1),
(5, 1, 11, 'Premium Pullover Hoodie', 'premium-pullover-hoodie', 'StreetCore', 'Heavyweight fleece hoodie with a soft interior and roomy kangaroo pocket.', '{"Material": "Cotton-polyester fleece", "Fit": "Relaxed", "Pockets": "Kangaroo / side", "Care": "Machine wash cold", "Brand": "StreetCore", "Weight": "0.6 kg"}', 15500, 19500, 21, 100, 0.6, 4.9, 197, 'S,M,L,XL,XXL', 'Black,Grey,Navy', 1, DATE_ADD(NOW(), INTERVAL 24 HOUR), 1, 0, 0, 285, 1),
(6, 1, 11, 'Zip-Up Fleece Hoodie', 'zip-up-fleece-hoodie', 'StreetCore', 'Warm zip-up hoodie with ribbed cuffs, perfect for harmattan season.', '{"Material": "Cotton-polyester fleece", "Fit": "Relaxed", "Pockets": "Kangaroo / side", "Care": "Machine wash cold", "Brand": "StreetCore", "Weight": "0.7 kg"}', 28500, 35000, 19, 45, 0.7, 4.4, 234, 'S,M,L,XL,XXL', 'Black,Grey,Navy', 0, NULL, 0, 0, 1, 338, 1),
(7, 2, 12, 'Urban Street Sneakers', 'urban-street-sneakers', 'StepForward', 'All-day comfort sneakers with a cushioned insole and grippy sole.', '{"Upper": "Synthetic / canvas", "Sole": "Rubber", "Closure": "Lace-up", "Use": "Casual", "Brand": "StepForward", "Weight": "0.9 kg"}', 28000, 35000, 20, 60, 0.9, 3.9, 31, '40,41,42,43,44,45', 'White,Black', 0, NULL, 1, 0, 1, 391, 1),
(8, 2, 12, 'Retro Low-Top Sneakers', 'retro-low-top-sneakers', 'StepForward', 'Retro-inspired low-tops that pair with jeans, shorts and joggers.', '{"Upper": "Synthetic / canvas", "Sole": "Rubber", "Closure": "Lace-up", "Use": "Casual", "Brand": "StepForward", "Weight": "0.8 kg"}', 24500, 30000, 18, 48, 0.8, 4.6, 68, '40,41,42,43,44,45', 'White,Black', 1, DATE_ADD(NOW(), INTERVAL 60 HOUR), 0, 1, 0, 444, 1),
(9, 2, 13, 'Leather Penny Loafers', 'leather-penny-loafers', 'Gentry', 'Smooth genuine leather loafers for smart-casual and office wear.', '{"Upper": "Genuine leather", "Sole": "Rubber / leather", "Closure": "Slip-on", "Use": "Formal / smart casual", "Brand": "Gentry", "Weight": "0.8 kg"}', 32000, 42000, 24, 35, 0.8, 4.1, 105, '40,41,42,43,44,45', 'Black,Brown', 0, NULL, 0, 0, 1, 497, 1),
(10, 2, 14, 'Block Heel Pumps', 'block-heel-pumps', 'Elara', 'Stable block heels that look elegant and stay comfortable for hours.', '{"Upper": "Faux leather / suede", "Heel": "Block / stiletto", "Closure": "Slip-on", "Use": "Party / office", "Brand": "Elara", "Weight": "0.6 kg"}', 22000, 28000, 21, 40, 0.6, 4.8, 142, '36,37,38,39,40,41', 'Black,Nude,Red', 0, NULL, 0, 0, 1, 70, 1),
(11, 2, 15, 'Pro Runner Sports Shoes', 'pro-runner-sports-shoes', 'SwiftPace', 'Lightweight running shoes with breathable mesh and responsive EVA cushioning.', '{"Upper": "Breathable mesh", "Sole": "Cushioned EVA", "Closure": "Lace-up", "Use": "Running / gym", "Brand": "SwiftPace", "Weight": "0.7 kg"}', 45000, 60000, 25, 52, 0.7, 4.3, 179, '40,41,42,43,44,45', 'Black,Blue,Grey', 0, NULL, 1, 0, 1, 123, 1),
(12, 2, 13, 'Handcrafted Leather Loafers', 'handcrafted-leather-loafers', 'Gentry', 'Premium handcrafted loafers in full-grain leather with a hand-finished sole.', '{"Upper": "Genuine leather", "Sole": "Rubber / leather", "Closure": "Slip-on", "Use": "Formal / smart casual", "Brand": "Gentry", "Weight": "1.0 kg"}', 120000, 150000, 20, 12, 1.0, 3.8, 216, '40,41,42,43,44,45', 'Black,Brown', 0, NULL, 0, 1, 0, 176, 1),
(13, 3, 16, 'Classic Steel Analog Watch', 'classic-steel-analog-watch', 'Chronos', 'Timeless stainless steel analog watch with a scratch-resistant crystal.', '{"Movement": "Quartz", "Case": "Stainless steel", "Water resistance": "30M", "Warranty": "1 year", "Brand": "Chronos", "Weight": "0.3 kg"}', 38000, 50000, 24, 30, 0.3, 4.5, 13, NULL, 'Silver,Black', 1, DATE_ADD(NOW(), INTERVAL 60 HOUR), 1, 0, 0, 229, 1),
(14, 3, 16, 'Rose Gold Ladies Analog Watch', 'rose-gold-ladies-analog-watch', 'Chronos', 'Slim rose gold case with a mesh strap, an elegant everyday watch.', '{"Movement": "Quartz", "Case": "Stainless steel", "Water resistance": "30M", "Warranty": "1 year", "Brand": "Chronos", "Weight": "0.2 kg"}', 25000, 32000, 22, 38, 0.2, 4.0, 50, NULL, 'Silver,Black', 0, NULL, 0, 0, 1, 282, 1),
(15, 3, 17, 'Sport Digital Watch 50M', 'sport-digital-watch-50m', 'PulseTime', 'Rugged digital watch with stopwatch, alarm, backlight and 50M water resistance.', '{"Display": "LED / LCD", "Features": "Alarm, stopwatch, backlight", "Water resistance": "50M", "Warranty": "1 year", "Brand": "PulseTime", "Weight": "0.2 kg"}', 12000, 16500, 27, 85, 0.2, 4.7, 87, NULL, 'Black,Blue', 1, DATE_ADD(NOW(), INTERVAL 24 HOUR), 0, 0, 0, 335, 1),
(16, 3, 17, 'Retro LED Digital Watch', 'retro-led-digital-watch', 'PulseTime', 'Throwback LED display in a modern metal case.', '{"Display": "LED / LCD", "Features": "Alarm, stopwatch, backlight", "Water resistance": "50M", "Warranty": "1 year", "Brand": "PulseTime", "Weight": "0.2 kg"}', 14500, 18000, 19, 40, 0.2, 4.2, 124, NULL, 'Black,Blue', 0, NULL, 0, 1, 0, 388, 1),
(17, 3, 18, 'Vertex Active 2 Smartwatch', 'vertex-active-2-smartwatch', 'Vertex', 'AMOLED display, heart-rate and SpO2 tracking, GPS and week-long battery.', '{"Display": "AMOLED", "Battery": "Up to 7 days", "Features": "Heart rate, SpO2, GPS, notifications", "Warranty": "1 year", "Brand": "Vertex", "Weight": "0.3 kg"}', 85000, 110000, 23, 25, 0.3, 4.9, 161, NULL, 'Black,Silver', 0, NULL, 1, 0, 1, 441, 1),
(18, 3, 16, 'Luxury Automatic Chronograph', 'luxury-automatic-chronograph', 'Meridian', 'Automatic movement, sapphire crystal and a polished steel bracelet.', '{"Movement": "Quartz", "Case": "Stainless steel", "Water resistance": "30M", "Warranty": "1 year", "Brand": "Meridian", "Weight": "0.5 kg"}', 250000, 320000, 22, 6, 0.5, 4.4, 198, NULL, 'Silver,Black', 0, NULL, 0, 0, 1, 494, 1),
(19, 4, 19, 'Classic Snapback Cap', 'classic-snapback-cap', 'CapCity', 'Flat-brim snapback in cotton twill with an adjustable snap closure.', '{"Material": "Cotton twill", "Closure": "Adjustable snap", "Fit": "One size", "Care": "Spot clean", "Brand": "CapCity", "Weight": "0.2 kg"}', 6500, 8500, 24, 120, 0.2, 3.9, 235, 'One Size', 'Black,White,Navy', 1, DATE_ADD(NOW(), INTERVAL 72 HOUR), 0, 0, 0, 67, 1),
(20, 4, 19, 'Embroidered Logo Snapback', 'embroidered-logo-snapback', 'CapCity', 'Premium embroidered snapback with a structured crown.', '{"Material": "Cotton twill", "Closure": "Adjustable snap", "Fit": "One size", "Care": "Spot clean", "Brand": "CapCity", "Weight": "0.2 kg"}', 7500, 9500, 21, 90, 0.2, 4.6, 32, 'One Size', 'Black,White,Navy', 0, NULL, 0, 0, 0, 120, 1),
(21, 4, 20, 'Fitted Baseball Cap', 'fitted-baseball-cap', 'TopFlight', 'Curved-brim fitted cap with a comfortable sweatband.', '{"Material": "Cotton / wool blend", "Closure": "Elastic fit", "Crown": "Structured", "Care": "Spot clean", "Brand": "TopFlight", "Weight": "0.2 kg"}', 8500, 11000, 23, 70, 0.2, 4.1, 69, 'S/M,L/XL', 'Black,Navy', 0, NULL, 1, 0, 0, 173, 1),
(22, 4, 20, 'Wool Blend Fitted Cap', 'wool-blend-fitted-cap', 'TopFlight', 'Premium wool blend fitted cap that holds its shape.', '{"Material": "Cotton / wool blend", "Closure": "Elastic fit", "Crown": "Structured", "Care": "Spot clean", "Brand": "TopFlight", "Weight": "0.3 kg"}', 15000, 19000, 21, 28, 0.3, 4.8, 106, 'S/M,L/XL', 'Black,Navy', 0, NULL, 0, 1, 0, 226, 1),
(23, 4, 21, 'Canvas Bucket Hat', 'canvas-bucket-hat', 'SunDrift', 'Lightweight canvas bucket hat with a wide brim for sun cover.', '{"Material": "Cotton canvas", "Fit": "Wide brim", "Fit size": "One size", "Care": "Hand wash", "Brand": "SunDrift", "Weight": "0.1 kg"}', 4000, 5500, 27, 110, 0.1, 4.3, 143, 'One Size', 'Beige,Black,Olive', 1, DATE_ADD(NOW(), INTERVAL 60 HOUR), 0, 0, 0, 279, 1),
(24, 4, 21, 'Reversible Bucket Hat', 'reversible-bucket-hat', 'SunDrift', 'Two looks in one: wear it plain or patterned.', '{"Material": "Cotton canvas", "Fit": "Wide brim", "Fit size": "One size", "Care": "Hand wash", "Brand": "SunDrift", "Weight": "0.1 kg"}', 5500, 7500, 27, 75, 0.1, 3.8, 180, 'One Size', 'Beige,Black,Olive', 0, NULL, 0, 0, 0, 332, 1),
(25, 5, 22, 'Royal Blues FC Home Jersey 2026', 'royal-blues-fc-home-jersey-2026', 'KitLab', 'Official-style replica home shirt with breathable fabric.', '{"Material": "Breathable polyester", "Fit": "Regular", "Season": "2026", "Care": "Machine wash cold", "Brand": "KitLab", "Weight": "0.4 kg"}', 18500, 24000, 23, 150, 0.4, 4.5, 217, 'S,M,L,XL,XXL', 'Royal Blue,White', 1, DATE_ADD(NOW(), INTERVAL 24 HOUR), 1, 0, 0, 385, 1),
(26, 5, 22, 'Capital Reds FC Away Jersey 2026', 'capital-reds-fc-away-jersey-2026', 'KitLab', 'Away shirt with moisture-wicking fabric and embroidered crest.', '{"Material": "Breathable polyester", "Fit": "Regular", "Season": "2026", "Care": "Machine wash cold", "Brand": "KitLab", "Weight": "0.4 kg"}', 17500, 23000, 24, 120, 0.4, 4.0, 14, 'S,M,L,XL,XXL', 'Red,White', 0, NULL, 0, 0, 0, 438, 1),
(27, 5, 23, 'Green Eagles National Team Home Jersey', 'green-eagles-national-team-home-jersey', 'KitLab', 'Replica national team home jersey in vibrant green.', '{"Material": "Breathable polyester", "Fit": "Regular", "Season": "2026", "Care": "Machine wash cold", "Brand": "KitLab", "Weight": "0.4 kg"}', 22000, 28000, 21, 200, 0.4, 4.7, 51, 'S,M,L,XL,XXL', 'Green,White', 0, NULL, 1, 0, 1, 491, 1),
(28, 5, 23, 'Green Eagles National Team Away Jersey', 'green-eagles-national-team-away-jersey', 'KitLab', 'Clean white away jersey with green trim.', '{"Material": "Breathable polyester", "Fit": "Regular", "Season": "2026", "Care": "Machine wash cold", "Brand": "KitLab", "Weight": "0.4 kg"}', 20500, 26000, 21, 140, 0.4, 4.2, 88, 'S,M,L,XL,XXL', 'White,Green', 0, NULL, 0, 1, 0, 64, 1),
(29, 5, 24, 'Pro Court Basketball Jersey', 'pro-court-basketball-jersey', 'CourtKing', 'Loose-fit mesh jersey built for the court.', '{"Material": "Moisture-wicking mesh", "Fit": "Loose", "Style": "Sleeveless", "Care": "Machine wash cold", "Brand": "CourtKing", "Weight": "0.3 kg"}', 9000, 12000, 25, 95, 0.3, 4.9, 125, 'S,M,L,XL,XXL', 'Black,Red,Yellow', 0, NULL, 0, 0, 0, 117, 1),
(30, 5, 23, 'Authentic Player-Version Match Jersey', 'authentic-player-version-match-jersey', 'KitLab', 'Player-version jersey with a slim athletic fit and heat-sealed badge.', '{"Material": "Breathable polyester", "Fit": "Regular", "Season": "2026", "Care": "Machine wash cold", "Brand": "KitLab", "Weight": "0.5 kg"}', 45000, 58000, 22, 20, 0.5, 4.4, 162, 'S,M,L,XL,XXL', 'Green,White', 0, NULL, 0, 1, 1, 170, 1),
(31, 6, 25, 'Shockproof Silicone Phone Case', 'shockproof-silicone-phone-case', 'GuardX', 'Soft-touch silicone case with raised edges for camera and screen protection.', '{"Material": "Silicone / TPU", "Protection": "Drop-tested", "Compatibility": "See size options", "Wireless charging": "Supported", "Brand": "GuardX", "Weight": "0.1 kg"}', 2500, 3500, 29, 300, 0.1, 3.9, 199, 'iPhone 14,iPhone 15,Galaxy S23,Galaxy S24', 'Black,Clear,Blue', 1, DATE_ADD(NOW(), INTERVAL 36 HOUR), 1, 0, 0, 223, 1),
(32, 6, 25, 'Clear Magnetic Hard Case', 'clear-magnetic-hard-case', 'GuardX', 'Crystal-clear case with a built-in magnetic ring for wireless chargers.', '{"Material": "Silicone / TPU", "Protection": "Drop-tested", "Compatibility": "See size options", "Wireless charging": "Supported", "Brand": "GuardX", "Weight": "0.1 kg"}', 4500, 6000, 25, 160, 0.1, 4.6, 236, 'iPhone 14,iPhone 15,Galaxy S23,Galaxy S24', 'Black,Clear,Blue', 0, NULL, 0, 0, 0, 276, 1),
(33, 6, 26, '65W GaN Fast Charger', '65w-gan-fast-charger', 'VoltEdge', 'Compact GaN charger that powers phone and laptop at full speed.', '{"Output": "Fast charge", "Ports": "USB-C / USB-A", "Safety": "Over-voltage protection", "Warranty": "6 months", "Brand": "VoltEdge", "Weight": "0.3 kg"}', 12500, 16000, 22, 80, 0.3, 4.1, 33, NULL, 'White,Black', 1, DATE_ADD(NOW(), INTERVAL 60 HOUR), 0, 0, 0, 329, 1),
(34, 6, 27, 'True Wireless ANC Earbuds', 'true-wireless-anc-earbuds', 'SoundNest', 'Active noise cancelling earbuds with deep bass and 30-hour battery life.', '{"Bluetooth": "5.3", "Battery": "Up to 30h with case", "Features": "Noise cancelling, touch control", "Warranty": "6 months", "Brand": "SoundNest", "Weight": "0.1 kg"}', 28000, 38000, 26, 65, 0.1, 4.8, 70, NULL, 'Black,White', 0, NULL, 1, 0, 1, 382, 1),
(35, 6, 28, '30,000mAh 100W Power Bank', '30-000mah-100w-power-bank', 'VoltEdge', 'Huge capacity with 100W USB-C PD output, enough to charge a laptop.', '{"Capacity": "High capacity", "Ports": "USB-C PD / USB-A", "Safety": "Multi-layer protection", "Warranty": "6 months", "Brand": "VoltEdge", "Weight": "0.8 kg"}', 85000, 105000, 19, 15, 0.8, 4.3, 107, NULL, 'Black', 0, NULL, 0, 1, 0, 435, 1),
(36, 6, 29, '9H Tempered Glass Protector (2-Pack)', '9h-tempered-glass-protector-2-pack', 'GuardX', 'Scratch-resistant 9H glass with easy bubble-free installation.', '{"Material": "9H tempered glass", "Pack": "2 pieces", "Coating": "Oleophobic", "Install": "Bubble-free", "Brand": "GuardX", "Weight": "0.1 kg"}', 2800, 4000, 30, 400, 0.1, 3.8, 144, 'iPhone 14,iPhone 15,Galaxy S23,Galaxy S24', 'Clear', 0, NULL, 0, 0, 0, 488, 1),
(37, 7, 30, 'Urban Commuter Backpack', 'urban-commuter-backpack', 'PackRite', 'Water-resistant backpack with a padded laptop sleeve and hidden pocket.', '{"Material": "Water-resistant polyester", "Compartments": "Multiple", "Laptop sleeve": "Up to 15.6\\"", "Straps": "Padded", "Brand": "PackRite", "Weight": "0.8 kg"}', 18500, 24000, 23, 70, 0.8, 4.5, 181, NULL, 'Black,Grey', 1, DATE_ADD(NOW(), INTERVAL 48 HOUR), 1, 0, 1, 61, 1),
(38, 7, 30, 'Waterproof Travel Backpack 40L', 'waterproof-travel-backpack-40l', 'PackRite', '40-litre roll-top travel pack built for trips and heavy loads.', '{"Material": "Water-resistant polyester", "Compartments": "Multiple", "Laptop sleeve": "Up to 15.6\\"", "Straps": "Padded", "Brand": "PackRite", "Weight": "1.2 kg"}', 28000, 36000, 22, 30, 1.2, 4.0, 218, NULL, 'Black,Grey', 0, NULL, 0, 1, 0, 114, 1),
(39, 7, 31, 'Classic Leather Tote Handbag', 'classic-leather-tote-handbag', 'Elara', 'Roomy leather tote with a structured shape and zip closure.', '{"Material": "PU / genuine leather", "Closure": "Zip / magnetic", "Lining": "Fabric", "Straps": "Detachable", "Brand": "Elara", "Weight": "0.9 kg"}', 45000, 60000, 25, 22, 0.9, 4.7, 15, NULL, 'Black,Tan', 0, NULL, 1, 0, 0, 167, 1),
(40, 7, 31, 'Designer-Style Leather Satchel', 'designer-style-leather-satchel', 'Elara', 'Luxury-look satchel with gold hardware and a detachable strap.', '{"Material": "PU / genuine leather", "Closure": "Zip / magnetic", "Lining": "Fabric", "Straps": "Detachable", "Brand": "Elara", "Weight": "1.1 kg"}', 90000, 115000, 22, 10, 1.1, 4.2, 52, NULL, 'Black,Tan', 0, NULL, 0, 1, 1, 220, 1),
(41, 7, 32, 'Mini Crossbody Sling Bag', 'mini-crossbody-sling-bag', 'LagosLine', 'Compact sling bag for phone, keys and cards.', '{"Material": "PU leather / nylon", "Closure": "Zip", "Strap": "Adjustable", "Compartments": "2", "Brand": "LagosLine", "Weight": "0.4 kg"}', 10000, 14000, 29, 85, 0.4, 4.9, 89, NULL, 'Black,Brown', 1, DATE_ADD(NOW(), INTERVAL 36 HOUR), 0, 0, 0, 273, 1),
(42, 7, 33, 'Padded Laptop Bag 15.6"', 'padded-laptop-bag-15-6', 'PackRite', 'Shock-absorbing laptop bag with extra pockets and a trolley strap.', '{"Material": "Padded polyester", "Fits": "Up to 15.6\\" laptops", "Closure": "Zip", "Straps": "Shoulder + handle", "Brand": "PackRite", "Weight": "0.9 kg"}', 22000, 29000, 24, 44, 0.9, 4.4, 126, NULL, 'Black,Grey', 0, NULL, 0, 0, 0, 326, 1),
(43, 8, 34, 'Polarized Aviator Sunglasses', 'polarized-aviator-sunglasses', 'OptiVue', 'Polarized UV400 lenses in a lightweight metal aviator frame.', '{"Frame": "Metal / acetate", "Lens": "UV400 protection", "Polarized": "As described", "Case": "Included", "Brand": "OptiVue", "Weight": "0.1 kg"}', 14500, 19000, 24, 60, 0.1, 3.9, 163, NULL, 'Black,Tortoise', 1, DATE_ADD(NOW(), INTERVAL 60 HOUR), 0, 0, 1, 379, 1),
(44, 8, 34, 'Classic Wayfarer Sunglasses', 'classic-wayfarer-sunglasses', 'OptiVue', 'The everyday wayfarer in durable acetate with UV400 lenses.', '{"Frame": "Metal / acetate", "Lens": "UV400 protection", "Polarized": "As described", "Case": "Included", "Brand": "OptiVue", "Weight": "0.1 kg"}', 9500, 13000, 27, 90, 0.1, 4.6, 200, NULL, 'Black,Tortoise', 0, NULL, 1, 0, 0, 432, 1),
(45, 8, 35, 'Blue-Light Blocking Glasses', 'blue-light-blocking-glasses', 'ClearView', 'Reduce eye strain from screens with a blue-light filter.', '{"Frame": "Lightweight TR90", "Lens": "Blue-light filter", "Use": "Screen / gaming", "Case": "Included", "Brand": "ClearView", "Weight": "0.1 kg"}', 6000, 8500, 29, 130, 0.1, 4.1, 237, NULL, 'Black,Clear', 0, NULL, 0, 0, 0, 485, 1),
(46, 8, 35, 'Anti-Fatigue Computer Glasses', 'anti-fatigue-computer-glasses', 'ClearView', 'Lightweight TR90 frame with anti-glare, blue-light filtering lenses.', '{"Frame": "Lightweight TR90", "Lens": "Blue-light filter", "Use": "Screen / gaming", "Case": "Included", "Brand": "ClearView", "Weight": "0.1 kg"}', 8500, 11500, 26, 75, 0.1, 4.8, 34, NULL, 'Black,Clear', 0, NULL, 0, 1, 0, 58, 1),
(47, 8, 36, 'Round Metal Fashion Frames', 'round-metal-fashion-frames', 'Vista', 'Thin round metal frames with a timeless vintage look.', '{"Frame": "Metal / titanium", "Lens": "Clear / demo", "Fit": "Unisex", "Case": "Included", "Brand": "Vista", "Weight": "0.1 kg"}', 12000, 16000, 25, 50, 0.1, 4.3, 71, NULL, 'Gold,Silver,Black', 0, NULL, 0, 0, 1, 111, 1),
(48, 8, 36, 'Titanium Designer Frames', 'titanium-designer-frames', 'Vista', 'Ultra-light titanium frames with spring hinges.', '{"Frame": "Metal / titanium", "Lens": "Clear / demo", "Fit": "Unisex", "Case": "Included", "Brand": "Vista", "Weight": "0.2 kg"}', 55000, 70000, 21, 14, 0.2, 3.8, 108, NULL, 'Gold,Silver,Black', 0, NULL, 0, 1, 0, 164, 1);

-- Product images (placeholders: add real photos under assets/images/products/)
INSERT INTO `product_images` (`id`, `product_id`, `image_path`, `alt_text`, `is_primary`, `sort_order`) VALUES
(NULL, 1, 'assets/images/products/classic-oxford-button-down-shirt-1.jpg', 'Classic Oxford Button-Down Shirt', 1, 1),
(NULL, 1, 'assets/images/products/classic-oxford-button-down-shirt-2.jpg', 'Classic Oxford Button-Down Shirt', 0, 2),
(NULL, 1, 'assets/images/products/classic-oxford-button-down-shirt-3.jpg', 'Classic Oxford Button-Down Shirt', 0, 3),
(NULL, 2, 'assets/images/products/slim-fit-linen-shirt-1.jpg', 'Slim Fit Linen Shirt', 1, 1),
(NULL, 2, 'assets/images/products/slim-fit-linen-shirt-2.jpg', 'Slim Fit Linen Shirt', 0, 2),
(NULL, 3, 'assets/images/products/printed-ankara-short-sleeve-shirt-1.jpg', 'Printed Ankara Short-Sleeve Shirt', 1, 1),
(NULL, 3, 'assets/images/products/printed-ankara-short-sleeve-shirt-2.jpg', 'Printed Ankara Short-Sleeve Shirt', 0, 2),
(NULL, 3, 'assets/images/products/printed-ankara-short-sleeve-shirt-3.jpg', 'Printed Ankara Short-Sleeve Shirt', 0, 3),
(NULL, 4, 'assets/images/products/slim-stretch-denim-jeans-1.jpg', 'Slim Stretch Denim Jeans', 1, 1),
(NULL, 4, 'assets/images/products/slim-stretch-denim-jeans-2.jpg', 'Slim Stretch Denim Jeans', 0, 2),
(NULL, 4, 'assets/images/products/slim-stretch-denim-jeans-3.jpg', 'Slim Stretch Denim Jeans', 0, 3),
(NULL, 5, 'assets/images/products/premium-pullover-hoodie-1.jpg', 'Premium Pullover Hoodie', 1, 1),
(NULL, 5, 'assets/images/products/premium-pullover-hoodie-2.jpg', 'Premium Pullover Hoodie', 0, 2),
(NULL, 5, 'assets/images/products/premium-pullover-hoodie-3.jpg', 'Premium Pullover Hoodie', 0, 3),
(NULL, 6, 'assets/images/products/zip-up-fleece-hoodie-1.jpg', 'Zip-Up Fleece Hoodie', 1, 1),
(NULL, 6, 'assets/images/products/zip-up-fleece-hoodie-2.jpg', 'Zip-Up Fleece Hoodie', 0, 2),
(NULL, 6, 'assets/images/products/zip-up-fleece-hoodie-3.jpg', 'Zip-Up Fleece Hoodie', 0, 3),
(NULL, 7, 'assets/images/products/urban-street-sneakers-1.jpg', 'Urban Street Sneakers', 1, 1),
(NULL, 7, 'assets/images/products/urban-street-sneakers-2.jpg', 'Urban Street Sneakers', 0, 2),
(NULL, 7, 'assets/images/products/urban-street-sneakers-3.jpg', 'Urban Street Sneakers', 0, 3),
(NULL, 8, 'assets/images/products/retro-low-top-sneakers-1.jpg', 'Retro Low-Top Sneakers', 1, 1),
(NULL, 8, 'assets/images/products/retro-low-top-sneakers-2.jpg', 'Retro Low-Top Sneakers', 0, 2),
(NULL, 8, 'assets/images/products/retro-low-top-sneakers-3.jpg', 'Retro Low-Top Sneakers', 0, 3),
(NULL, 9, 'assets/images/products/leather-penny-loafers-1.jpg', 'Leather Penny Loafers', 1, 1),
(NULL, 9, 'assets/images/products/leather-penny-loafers-2.jpg', 'Leather Penny Loafers', 0, 2),
(NULL, 9, 'assets/images/products/leather-penny-loafers-3.jpg', 'Leather Penny Loafers', 0, 3),
(NULL, 10, 'assets/images/products/block-heel-pumps-1.jpg', 'Block Heel Pumps', 1, 1),
(NULL, 10, 'assets/images/products/block-heel-pumps-2.jpg', 'Block Heel Pumps', 0, 2),
(NULL, 10, 'assets/images/products/block-heel-pumps-3.jpg', 'Block Heel Pumps', 0, 3),
(NULL, 11, 'assets/images/products/pro-runner-sports-shoes-1.jpg', 'Pro Runner Sports Shoes', 1, 1),
(NULL, 11, 'assets/images/products/pro-runner-sports-shoes-2.jpg', 'Pro Runner Sports Shoes', 0, 2),
(NULL, 11, 'assets/images/products/pro-runner-sports-shoes-3.jpg', 'Pro Runner Sports Shoes', 0, 3),
(NULL, 12, 'assets/images/products/handcrafted-leather-loafers-1.jpg', 'Handcrafted Leather Loafers', 1, 1),
(NULL, 12, 'assets/images/products/handcrafted-leather-loafers-2.jpg', 'Handcrafted Leather Loafers', 0, 2),
(NULL, 13, 'assets/images/products/classic-steel-analog-watch-1.jpg', 'Classic Steel Analog Watch', 1, 1),
(NULL, 13, 'assets/images/products/classic-steel-analog-watch-2.jpg', 'Classic Steel Analog Watch', 0, 2),
(NULL, 13, 'assets/images/products/classic-steel-analog-watch-3.jpg', 'Classic Steel Analog Watch', 0, 3),
(NULL, 14, 'assets/images/products/rose-gold-ladies-analog-watch-1.jpg', 'Rose Gold Ladies Analog Watch', 1, 1),
(NULL, 14, 'assets/images/products/rose-gold-ladies-analog-watch-2.jpg', 'Rose Gold Ladies Analog Watch', 0, 2),
(NULL, 14, 'assets/images/products/rose-gold-ladies-analog-watch-3.jpg', 'Rose Gold Ladies Analog Watch', 0, 3),
(NULL, 15, 'assets/images/products/sport-digital-watch-50m-1.jpg', 'Sport Digital Watch 50M', 1, 1),
(NULL, 15, 'assets/images/products/sport-digital-watch-50m-2.jpg', 'Sport Digital Watch 50M', 0, 2),
(NULL, 15, 'assets/images/products/sport-digital-watch-50m-3.jpg', 'Sport Digital Watch 50M', 0, 3),
(NULL, 16, 'assets/images/products/retro-led-digital-watch-1.jpg', 'Retro LED Digital Watch', 1, 1),
(NULL, 16, 'assets/images/products/retro-led-digital-watch-2.jpg', 'Retro LED Digital Watch', 0, 2),
(NULL, 17, 'assets/images/products/vertex-active-2-smartwatch-1.jpg', 'Vertex Active 2 Smartwatch', 1, 1),
(NULL, 17, 'assets/images/products/vertex-active-2-smartwatch-2.jpg', 'Vertex Active 2 Smartwatch', 0, 2),
(NULL, 17, 'assets/images/products/vertex-active-2-smartwatch-3.jpg', 'Vertex Active 2 Smartwatch', 0, 3),
(NULL, 18, 'assets/images/products/luxury-automatic-chronograph-1.jpg', 'Luxury Automatic Chronograph', 1, 1),
(NULL, 18, 'assets/images/products/luxury-automatic-chronograph-2.jpg', 'Luxury Automatic Chronograph', 0, 2),
(NULL, 18, 'assets/images/products/luxury-automatic-chronograph-3.jpg', 'Luxury Automatic Chronograph', 0, 3),
(NULL, 19, 'assets/images/products/classic-snapback-cap-1.jpg', 'Classic Snapback Cap', 1, 1),
(NULL, 19, 'assets/images/products/classic-snapback-cap-2.jpg', 'Classic Snapback Cap', 0, 2),
(NULL, 19, 'assets/images/products/classic-snapback-cap-3.jpg', 'Classic Snapback Cap', 0, 3),
(NULL, 20, 'assets/images/products/embroidered-logo-snapback-1.jpg', 'Embroidered Logo Snapback', 1, 1),
(NULL, 20, 'assets/images/products/embroidered-logo-snapback-2.jpg', 'Embroidered Logo Snapback', 0, 2),
(NULL, 21, 'assets/images/products/fitted-baseball-cap-1.jpg', 'Fitted Baseball Cap', 1, 1),
(NULL, 21, 'assets/images/products/fitted-baseball-cap-2.jpg', 'Fitted Baseball Cap', 0, 2),
(NULL, 21, 'assets/images/products/fitted-baseball-cap-3.jpg', 'Fitted Baseball Cap', 0, 3),
(NULL, 22, 'assets/images/products/wool-blend-fitted-cap-1.jpg', 'Wool Blend Fitted Cap', 1, 1),
(NULL, 22, 'assets/images/products/wool-blend-fitted-cap-2.jpg', 'Wool Blend Fitted Cap', 0, 2),
(NULL, 23, 'assets/images/products/canvas-bucket-hat-1.jpg', 'Canvas Bucket Hat', 1, 1),
(NULL, 23, 'assets/images/products/canvas-bucket-hat-2.jpg', 'Canvas Bucket Hat', 0, 2),
(NULL, 23, 'assets/images/products/canvas-bucket-hat-3.jpg', 'Canvas Bucket Hat', 0, 3),
(NULL, 24, 'assets/images/products/reversible-bucket-hat-1.jpg', 'Reversible Bucket Hat', 1, 1),
(NULL, 24, 'assets/images/products/reversible-bucket-hat-2.jpg', 'Reversible Bucket Hat', 0, 2),
(NULL, 25, 'assets/images/products/royal-blues-fc-home-jersey-2026-1.jpg', 'Royal Blues FC Home Jersey 2026', 1, 1),
(NULL, 25, 'assets/images/products/royal-blues-fc-home-jersey-2026-2.jpg', 'Royal Blues FC Home Jersey 2026', 0, 2),
(NULL, 25, 'assets/images/products/royal-blues-fc-home-jersey-2026-3.jpg', 'Royal Blues FC Home Jersey 2026', 0, 3),
(NULL, 26, 'assets/images/products/capital-reds-fc-away-jersey-2026-1.jpg', 'Capital Reds FC Away Jersey 2026', 1, 1),
(NULL, 26, 'assets/images/products/capital-reds-fc-away-jersey-2026-2.jpg', 'Capital Reds FC Away Jersey 2026', 0, 2),
(NULL, 27, 'assets/images/products/green-eagles-national-team-home-jersey-1.jpg', 'Green Eagles National Team Home Jersey', 1, 1),
(NULL, 27, 'assets/images/products/green-eagles-national-team-home-jersey-2.jpg', 'Green Eagles National Team Home Jersey', 0, 2),
(NULL, 27, 'assets/images/products/green-eagles-national-team-home-jersey-3.jpg', 'Green Eagles National Team Home Jersey', 0, 3),
(NULL, 28, 'assets/images/products/green-eagles-national-team-away-jersey-1.jpg', 'Green Eagles National Team Away Jersey', 1, 1),
(NULL, 28, 'assets/images/products/green-eagles-national-team-away-jersey-2.jpg', 'Green Eagles National Team Away Jersey', 0, 2),
(NULL, 29, 'assets/images/products/pro-court-basketball-jersey-1.jpg', 'Pro Court Basketball Jersey', 1, 1),
(NULL, 29, 'assets/images/products/pro-court-basketball-jersey-2.jpg', 'Pro Court Basketball Jersey', 0, 2),
(NULL, 30, 'assets/images/products/authentic-player-version-match-jersey-1.jpg', 'Authentic Player-Version Match Jersey', 1, 1),
(NULL, 30, 'assets/images/products/authentic-player-version-match-jersey-2.jpg', 'Authentic Player-Version Match Jersey', 0, 2),
(NULL, 30, 'assets/images/products/authentic-player-version-match-jersey-3.jpg', 'Authentic Player-Version Match Jersey', 0, 3),
(NULL, 31, 'assets/images/products/shockproof-silicone-phone-case-1.jpg', 'Shockproof Silicone Phone Case', 1, 1),
(NULL, 31, 'assets/images/products/shockproof-silicone-phone-case-2.jpg', 'Shockproof Silicone Phone Case', 0, 2),
(NULL, 31, 'assets/images/products/shockproof-silicone-phone-case-3.jpg', 'Shockproof Silicone Phone Case', 0, 3),
(NULL, 32, 'assets/images/products/clear-magnetic-hard-case-1.jpg', 'Clear Magnetic Hard Case', 1, 1),
(NULL, 32, 'assets/images/products/clear-magnetic-hard-case-2.jpg', 'Clear Magnetic Hard Case', 0, 2),
(NULL, 33, 'assets/images/products/65w-gan-fast-charger-1.jpg', '65W GaN Fast Charger', 1, 1),
(NULL, 33, 'assets/images/products/65w-gan-fast-charger-2.jpg', '65W GaN Fast Charger', 0, 2),
(NULL, 33, 'assets/images/products/65w-gan-fast-charger-3.jpg', '65W GaN Fast Charger', 0, 3),
(NULL, 34, 'assets/images/products/true-wireless-anc-earbuds-1.jpg', 'True Wireless ANC Earbuds', 1, 1),
(NULL, 34, 'assets/images/products/true-wireless-anc-earbuds-2.jpg', 'True Wireless ANC Earbuds', 0, 2),
(NULL, 34, 'assets/images/products/true-wireless-anc-earbuds-3.jpg', 'True Wireless ANC Earbuds', 0, 3),
(NULL, 35, 'assets/images/products/30-000mah-100w-power-bank-1.jpg', '30,000mAh 100W Power Bank', 1, 1),
(NULL, 35, 'assets/images/products/30-000mah-100w-power-bank-2.jpg', '30,000mAh 100W Power Bank', 0, 2),
(NULL, 36, 'assets/images/products/9h-tempered-glass-protector-2-pack-1.jpg', '9H Tempered Glass Protector (2-Pack)', 1, 1),
(NULL, 36, 'assets/images/products/9h-tempered-glass-protector-2-pack-2.jpg', '9H Tempered Glass Protector (2-Pack)', 0, 2),
(NULL, 37, 'assets/images/products/urban-commuter-backpack-1.jpg', 'Urban Commuter Backpack', 1, 1),
(NULL, 37, 'assets/images/products/urban-commuter-backpack-2.jpg', 'Urban Commuter Backpack', 0, 2),
(NULL, 37, 'assets/images/products/urban-commuter-backpack-3.jpg', 'Urban Commuter Backpack', 0, 3),
(NULL, 38, 'assets/images/products/waterproof-travel-backpack-40l-1.jpg', 'Waterproof Travel Backpack 40L', 1, 1),
(NULL, 38, 'assets/images/products/waterproof-travel-backpack-40l-2.jpg', 'Waterproof Travel Backpack 40L', 0, 2),
(NULL, 39, 'assets/images/products/classic-leather-tote-handbag-1.jpg', 'Classic Leather Tote Handbag', 1, 1),
(NULL, 39, 'assets/images/products/classic-leather-tote-handbag-2.jpg', 'Classic Leather Tote Handbag', 0, 2),
(NULL, 39, 'assets/images/products/classic-leather-tote-handbag-3.jpg', 'Classic Leather Tote Handbag', 0, 3),
(NULL, 40, 'assets/images/products/designer-style-leather-satchel-1.jpg', 'Designer-Style Leather Satchel', 1, 1),
(NULL, 40, 'assets/images/products/designer-style-leather-satchel-2.jpg', 'Designer-Style Leather Satchel', 0, 2),
(NULL, 40, 'assets/images/products/designer-style-leather-satchel-3.jpg', 'Designer-Style Leather Satchel', 0, 3),
(NULL, 41, 'assets/images/products/mini-crossbody-sling-bag-1.jpg', 'Mini Crossbody Sling Bag', 1, 1),
(NULL, 41, 'assets/images/products/mini-crossbody-sling-bag-2.jpg', 'Mini Crossbody Sling Bag', 0, 2),
(NULL, 41, 'assets/images/products/mini-crossbody-sling-bag-3.jpg', 'Mini Crossbody Sling Bag', 0, 3),
(NULL, 42, 'assets/images/products/padded-laptop-bag-15-6-1.jpg', 'Padded Laptop Bag 15.6"', 1, 1),
(NULL, 42, 'assets/images/products/padded-laptop-bag-15-6-2.jpg', 'Padded Laptop Bag 15.6"', 0, 2),
(NULL, 43, 'assets/images/products/polarized-aviator-sunglasses-1.jpg', 'Polarized Aviator Sunglasses', 1, 1),
(NULL, 43, 'assets/images/products/polarized-aviator-sunglasses-2.jpg', 'Polarized Aviator Sunglasses', 0, 2),
(NULL, 43, 'assets/images/products/polarized-aviator-sunglasses-3.jpg', 'Polarized Aviator Sunglasses', 0, 3),
(NULL, 44, 'assets/images/products/classic-wayfarer-sunglasses-1.jpg', 'Classic Wayfarer Sunglasses', 1, 1),
(NULL, 44, 'assets/images/products/classic-wayfarer-sunglasses-2.jpg', 'Classic Wayfarer Sunglasses', 0, 2),
(NULL, 44, 'assets/images/products/classic-wayfarer-sunglasses-3.jpg', 'Classic Wayfarer Sunglasses', 0, 3),
(NULL, 45, 'assets/images/products/blue-light-blocking-glasses-1.jpg', 'Blue-Light Blocking Glasses', 1, 1),
(NULL, 45, 'assets/images/products/blue-light-blocking-glasses-2.jpg', 'Blue-Light Blocking Glasses', 0, 2),
(NULL, 46, 'assets/images/products/anti-fatigue-computer-glasses-1.jpg', 'Anti-Fatigue Computer Glasses', 1, 1),
(NULL, 46, 'assets/images/products/anti-fatigue-computer-glasses-2.jpg', 'Anti-Fatigue Computer Glasses', 0, 2),
(NULL, 47, 'assets/images/products/round-metal-fashion-frames-1.jpg', 'Round Metal Fashion Frames', 1, 1),
(NULL, 47, 'assets/images/products/round-metal-fashion-frames-2.jpg', 'Round Metal Fashion Frames', 0, 2),
(NULL, 47, 'assets/images/products/round-metal-fashion-frames-3.jpg', 'Round Metal Fashion Frames', 0, 3),
(NULL, 48, 'assets/images/products/titanium-designer-frames-1.jpg', 'Titanium Designer Frames', 1, 1),
(NULL, 48, 'assets/images/products/titanium-designer-frames-2.jpg', 'Titanium Designer Frames', 0, 2);

-- Shipping zones
INSERT INTO `shipping_zones` (`id`, `zone_name`, `zone_code`, `states`, `base_fee`, `fee_per_kg`, `estimated_days`, `est_days_min`, `est_days_max`, `is_active`) VALUES
(1, 'Zone A - Lagos & Ogun', 'A', 'Lagos,Ogun', 1500, 200, '1-2', 1, 2, 1),
(2, 'Zone B - South West', 'B', 'Oyo,Osun,Ondo,Ekiti,Kwara', 2500, 300, '2-3', 2, 3, 1),
(3, 'Zone C - South South', 'C', 'Rivers,Bayelsa,Delta,Edo,Akwa Ibom,Cross River', 3000, 350, '3-5', 3, 5, 1),
(4, 'Zone D - South East', 'D', 'Anambra,Enugu,Imo,Abia,Ebonyi', 3000, 350, '3-5', 3, 5, 1),
(5, 'Zone E - North Central', 'E', 'FCT Abuja,Niger,Benue,Kogi,Nasarawa,Plateau,Taraba', 3500, 400, '3-5', 3, 5, 1),
(6, 'Zone F - North West', 'F', 'Kano,Kaduna,Katsina,Sokoto,Zamfara,Kebbi,Jigawa', 4000, 450, '4-6', 4, 6, 1),
(7, 'Zone G - North East', 'G', 'Borno,Yobe,Adamawa,Gombe,Bauchi', 4500, 500, '5-7', 5, 7, 1);

-- Promo codes
INSERT INTO `promo_codes` (`id`, `code`, `type`, `value`, `min_order`, `max_discount`, `is_active`, `description`) VALUES
(1, 'WELCOME10', 'percent', 10, 0, NULL, 1, 'New customer 10% off'),
(2, 'SAVE2000', 'fixed', 2000, 15000, NULL, 1, 'â‚¦2,000 off orders above â‚¦15,000'),
(3, 'FLASH15', 'percent', 15, 30000, 500, 1, '15% flash promo on orders above â‚¦30,000');

-- Sample orders
INSERT INTO `orders` (`id`, `order_number`, `user_id`, `customer_name`, `customer_email`, `customer_phone`, `shipping_address`, `shipping_city`, `shipping_state`, `delivery_zone`, `estimated_delivery`, `subtotal`, `shipping_fee`, `discount`, `cod_fee`, `total`, `total_weight_kg`, `promo_code`, `payment_method`, `paystack_reference`, `payment_status`, `status`, `created_at`, `updated_at`) VALUES
(1, 'SV-2026-10001', 1, 'Chiamaka Okafor', 'chiamaka@example.com', '08031234567', '12 Admiralty Way, Lekki Phase 1', 'Lekki', 'Lagos', 'A', '1-2 days', 13500, 1580, 0, 0, 15080, 0.4, NULL, 'paystack', 'SV_SV202610001_0001', 'success', 'delivered', DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_SUB(NOW(), INTERVAL 20 DAY)),
(2, 'SV-2026-10002', 2, 'Tunde Adeyemi', 'tunde@example.com', '08052345678', '5 Ring Road, Ede', 'Ede', 'Osun', 'B', '2-3 days', 41000, 2890, 0, 0, 43890, 1.3, NULL, 'paystack', 'SV_SV202610002_0002', 'success', 'shipped', DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 'SV-2026-10003', 3, 'Aisha Bello', 'aisha@example.com', '08063456789', '22 Zaria Road', 'Kano', 'Kano', 'F', '4-6 days', 38000, 4135, 0, 500, 42635, 0.3, NULL, 'cod', NULL, 'pending', 'processing', DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(4, 'SV-2026-10004', 1, 'Chiamaka Okafor', 'chiamaka@example.com', '08031234567', '12 Admiralty Way, Lekki Phase 1', 'Lekki', 'Rivers', 'C', '3-5 days', 33000, 3315, 3300, 0, 33015, 0.9, 'WELCOME10', 'paystack', 'SV_SV202610004_0004', 'success', 'processing', DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(5, 'SV-2026-10005', 2, 'Tunde Adeyemi', 'tunde@example.com', '08052345678', '5 Ring Road, Ede', 'Ede', 'Lagos', 'A', '1-2 days', 15500, 1620, 0, 0, 17120, 0.6, NULL, 'bank_transfer', NULL, 'pending', 'pending', DATE_SUB(NOW(), INTERVAL 0 DAY), DATE_SUB(NOW(), INTERVAL 0 DAY)),
(6, 'SV-2026-10006', 3, 'Aisha Bello', 'aisha@example.com', '08063456789', '22 Zaria Road', 'Kano', 'Oyo', 'B', '2-3 days', 4000, 2530, 0, 0, 6530, 0.1, NULL, 'paystack', 'SV_SV202610006_0006', 'abandoned', 'abandoned', DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY)),
(7, 'SV-2026-10007', 2, 'Tunde Adeyemi', 'tunde@example.com', '08052345678', '5 Ring Road, Ede', 'Ede', 'Osun', 'B', '2-3 days', 103500, 0, 0, 0, 103500, 1.2, NULL, 'paystack', 'SV_SV202610007_0007', 'success', 'delivered', DATE_SUB(NOW(), INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(8, 'SV-2026-10008', 3, 'Aisha Bello', 'aisha@example.com', '08063456789', '22 Zaria Road', 'Kano', 'Kano', 'F', '4-6 days', 40000, 4135, 0, 0, 44135, 0.3, NULL, 'paystack', 'SV_SV202610008_0008', 'success', 'delivered', DATE_SUB(NOW(), INTERVAL 25 DAY), DATE_SUB(NOW(), INTERVAL 25 DAY));
INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `product_name`, `product_image`, `size`, `color`, `quantity`, `unit_price`, `line_total`) VALUES
(1, 1, 2, 'Slim Fit Linen Shirt', 'assets/images/products/slim-fit-linen-shirt-1.jpg', 'M', 'Navy', 1, 11000, 11000),
(2, 1, 31, 'Shockproof Silicone Phone Case', 'assets/images/products/shockproof-silicone-phone-case-1.jpg', 'iPhone 15', 'Black', 1, 2500, 2500),
(3, 2, 7, 'Urban Street Sneakers', 'assets/images/products/urban-street-sneakers-1.jpg', '43', 'White', 1, 28000, 28000),
(4, 2, 19, 'Classic Snapback Cap', 'assets/images/products/classic-snapback-cap-1.jpg', 'One Size', 'Black', 2, 6500, 13000),
(5, 3, 13, 'Classic Steel Analog Watch', 'assets/images/products/classic-steel-analog-watch-1.jpg', NULL, 'Silver', 1, 38000, 38000),
(6, 4, 37, 'Urban Commuter Backpack', 'assets/images/products/urban-commuter-backpack-1.jpg', NULL, 'Black', 1, 18500, 18500),
(7, 4, 43, 'Polarized Aviator Sunglasses', 'assets/images/products/polarized-aviator-sunglasses-1.jpg', NULL, 'Black', 1, 14500, 14500),
(8, 5, 5, 'Premium Pullover Hoodie', 'assets/images/products/premium-pullover-hoodie-1.jpg', 'L', 'Black', 1, 15500, 15500),
(9, 6, 23, 'Canvas Bucket Hat', 'assets/images/products/canvas-bucket-hat-1.jpg', 'One Size', 'Beige', 1, 4000, 4000),
(10, 7, 25, 'Royal Blues FC Home Jersey 2026', 'assets/images/products/royal-blues-fc-home-jersey-2026-1.jpg', 'L', 'Royal Blue', 1, 18500, 18500),
(11, 7, 35, '30,000mAh 100W Power Bank', 'assets/images/products/30-000mah-100w-power-bank-1.jpg', NULL, 'Black', 1, 85000, 85000),
(12, 8, 34, 'True Wireless ANC Earbuds', 'assets/images/products/true-wireless-anc-earbuds-1.jpg', NULL, 'White', 1, 28000, 28000),
(13, 8, 15, 'Sport Digital Watch 50M', 'assets/images/products/sport-digital-watch-50m-1.jpg', NULL, 'Black', 1, 12000, 12000);
INSERT INTO `order_status_history` (`id`, `order_id`, `status`, `created_at`) VALUES
(NULL, 1, 'pending', DATE_SUB(NOW(), INTERVAL 20 DAY)),
(NULL, 1, 'processing', DATE_SUB(NOW(), INTERVAL 19 DAY)),
(NULL, 1, 'shipped', DATE_SUB(NOW(), INTERVAL 18 DAY)),
(NULL, 1, 'delivered', DATE_SUB(NOW(), INTERVAL 17 DAY)),
(NULL, 2, 'pending', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(NULL, 2, 'processing', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(NULL, 2, 'shipped', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(NULL, 3, 'pending', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(NULL, 3, 'processing', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(NULL, 4, 'pending', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(NULL, 4, 'processing', DATE_SUB(NOW(), INTERVAL 0 DAY)),
(NULL, 5, 'pending', DATE_SUB(NOW(), INTERVAL 0 DAY)),
(NULL, 6, 'pending', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(NULL, 6, 'abandoned', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(NULL, 7, 'pending', DATE_SUB(NOW(), INTERVAL 30 DAY)),
(NULL, 7, 'processing', DATE_SUB(NOW(), INTERVAL 29 DAY)),
(NULL, 7, 'shipped', DATE_SUB(NOW(), INTERVAL 28 DAY)),
(NULL, 7, 'delivered', DATE_SUB(NOW(), INTERVAL 27 DAY)),
(NULL, 8, 'pending', DATE_SUB(NOW(), INTERVAL 25 DAY)),
(NULL, 8, 'processing', DATE_SUB(NOW(), INTERVAL 24 DAY)),
(NULL, 8, 'shipped', DATE_SUB(NOW(), INTERVAL 23 DAY)),
(NULL, 8, 'delivered', DATE_SUB(NOW(), INTERVAL 22 DAY));
INSERT INTO `payments` (`id`, `order_id`, `reference`, `gateway`, `amount_kobo`, `currency`, `status`, `gateway_response`, `channel`, `paid_at`) VALUES
(1, 1, 'SV_SV202610001_0001', 'paystack', 1508000, 'NGN', 'success', 'Successful', 'card', DATE_SUB(NOW(), INTERVAL 20 DAY)),
(2, 2, 'SV_SV202610002_0002', 'paystack', 4389000, 'NGN', 'success', 'Successful', 'card', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(4, 4, 'SV_SV202610004_0004', 'paystack', 3301500, 'NGN', 'success', 'Successful', 'card', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 6, 'SV_SV202610006_0006', 'paystack', 653000, 'NGN', 'abandoned', 'Abandoned by customer', NULL, NULL),
(7, 7, 'SV_SV202610007_0007', 'paystack', 10350000, 'NGN', 'success', 'Successful', 'card', DATE_SUB(NOW(), INTERVAL 30 DAY)),
(8, 8, 'SV_SV202610008_0008', 'paystack', 4413500, 'NGN', 'success', 'Successful', 'card', DATE_SUB(NOW(), INTERVAL 25 DAY));

-- Reviews (verified purchases from delivered orders)
INSERT INTO `reviews` (`id`, `product_id`, `user_id`, `order_id`, `rating`, `title`, `comment`, `is_approved`, `created_at`) VALUES
(1, 2, 1, 1, 5, 'Perfect fit', 'Great quality linen, exactly as described. Fast delivery too.', 1, DATE_SUB(NOW(), INTERVAL 9 DAY)),
(2, 31, 1, 1, 4, 'Solid case', 'Fits perfectly and feels premium for the price.', 1, DATE_SUB(NOW(), INTERVAL 8 DAY)),
(3, 25, 2, 7, 5, 'Looks amazing', 'The jersey feels light and the colour is exactly like the photos.', 1, DATE_SUB(NOW(), INTERVAL 7 DAY)),
(4, 35, 2, 7, 4, 'Charges everything', 'Big battery, charged my phone four times. A bit heavy.', 1, DATE_SUB(NOW(), INTERVAL 6 DAY)),
(5, 34, 3, 8, 5, 'Great sound', 'Noise cancelling is better than I expected at this price.', 1, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(6, 15, 3, 8, 4, 'Tough watch', 'Very sturdy and the backlight is bright.', 1, DATE_SUB(NOW(), INTERVAL 4 DAY));

INSERT INTO `wishlist` (`id`, `user_id`, `product_id`) VALUES
(1, 1, 17),
(2, 1, 40),
(3, 2, 34),
(4, 3, 44);
INSERT INTO `newsletter_subscribers` (`email`) VALUES
('subscriber1@example.com'),
('subscriber2@example.com'),
('subscriber3@example.com');
INSERT INTO `contact_messages` (`name`, `email`, `phone`, `subject`, `message`, `is_read`) VALUES
('Ngozi Eze', 'ngozi@example.com', '08011112222', 'Bulk order enquiry', 'Hello, I''d like a quote for 50 backpacks for my company. Please advise on wholesale pricing.', 0),
('Ibrahim Musa', 'ibrahim@example.com', NULL, 'Delivery to Kaduna', 'How long does delivery to Kaduna take, and do you ship watches there?', 1);

SET FOREIGN_KEY_CHECKS = 1;
-- End of database.sql
