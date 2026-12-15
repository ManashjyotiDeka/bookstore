-- =====================================================================
--  BookBazaar v3 — normalised schema (5NF) with a shared BOOK MASTER.
--
--  Fresh install: import this file into an EMPTY database.
--  Coming from v1/v2? Do NOT import this by hand — run install/migrate.php,
--  which renames your old tables, imports this schema and copies the data.
--
--  MariaDB 10.4+ / MySQL 8.0.16+ (CHECK constraints are enforced).
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- Reference data
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `languages` (
  `code` VARCHAR(3)  NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  PRIMARY KEY (`code`),
  UNIQUE KEY `uq_language_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `languages` (`code`, `name`) VALUES
 ('as','Assamese'),('bn','Bengali'),('en','English'),('hi','Hindi'),('brx','Bodo'),
 ('ne','Nepali'),('mni','Manipuri'),('or','Odia'),('sa','Sanskrit'),('ur','Urdu'),('mul','Multilingual');

CREATE TABLE IF NOT EXISTS `publishers` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(150) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_publisher_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Authors, editors, translators, illustrators — one person, one row.
CREATE TABLE IF NOT EXISTS `contributors` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(150) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_contributor_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `categories` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(100) NOT NULL,
  `description` TEXT NULL,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_category_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Stores and people
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `stores` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(150) NOT NULL,
  `description` TEXT NULL,
  `address`     VARCHAR(255) NULL,
  `phone`       VARCHAR(30)  NULL,
  `email`       VARCHAR(100) NULL,
  `status`      ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admins` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(50)  NOT NULL,
  `password`      VARCHAR(255) NOT NULL,
  `full_name`     VARCHAR(100) NULL,
  `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
  `last_login_at` DATETIME NULL,
  `last_login_ip` VARCHAR(45) NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admin_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `store_admins` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_id`      INT UNSIGNED NOT NULL,
  `username`      VARCHAR(50)  NOT NULL,
  `password`      VARCHAR(255) NOT NULL,
  `full_name`     VARCHAR(100) NULL,
  `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
  `last_login_at` DATETIME NULL,
  `last_login_ip` VARCHAR(45) NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_store_admin_username` (`username`),
  KEY `idx_store` (`store_id`),
  CONSTRAINT `fk_store_admin_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customers` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `phone`           CHAR(10)     NOT NULL,
  `name`            VARCHAR(150) NULL,
  `email`           VARCHAR(150) NULL,
  `default_address` TEXT NULL,
  `is_blocked`      TINYINT(1)   NOT NULL DEFAULT 0,
  `last_login_at`   DATETIME NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customer_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- BOOK MASTER (shared by every store)
--   books           = the work (title, language, description)
--   book_editions   = a specific edition (ISBN, publisher, year, MRP …)
--   book_contributors / book_categories = many-to-many facts of a work
--   edition_images  = cover/inside photos of one edition
-- created_by_store_id: the store that added the record (NULL = system admin).
-- Only that store (or the system admin) may edit it; only the admin may delete.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `books` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`               VARCHAR(255) NOT NULL,
  `subtitle`            VARCHAR(255) NULL,
  `language_code`       VARCHAR(3)   NULL,
  `description`         TEXT NULL,
  `created_by_store_id` INT UNSIGNED NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_title` (`title`(100)),
  KEY `idx_owner` (`created_by_store_id`),
  CONSTRAINT `fk_book_language` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`) ON UPDATE CASCADE,
  CONSTRAINT `fk_book_owner` FOREIGN KEY (`created_by_store_id`) REFERENCES `stores` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `book_contributors` (
  `book_id`        INT UNSIGNED NOT NULL,
  `contributor_id` INT UNSIGNED NOT NULL,
  `role`           ENUM('author','editor','translator','illustrator','compiler') NOT NULL DEFAULT 'author',
  `position`       TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'display order',
  PRIMARY KEY (`book_id`, `contributor_id`, `role`),
  KEY `idx_contributor` (`contributor_id`),
  CONSTRAINT `fk_bc_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bc_contributor` FOREIGN KEY (`contributor_id`) REFERENCES `contributors` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `book_categories` (
  `book_id`     INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`book_id`, `category_id`),
  KEY `idx_category` (`category_id`),
  CONSTRAINT `fk_bcat_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bcat_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `book_editions` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `book_id`             INT UNSIGNED NOT NULL,
  `isbn13`              CHAR(13)     NULL COMMENT 'ISBN-10s are converted to ISBN-13',
  `edition_label`       VARCHAR(60)  NULL COMMENT 'e.g. 1st, 2nd revised, Centenary',
  `publisher_id`        INT UNSIGNED NULL,
  `publication_year`    SMALLINT UNSIGNED NULL,
  `mrp`                 DECIMAL(10,2) NOT NULL,
  `pages`               SMALLINT UNSIGNED NULL,
  `binding`             ENUM('paperback','hardcover','board','spiral','other') NULL,
  `notes`               TEXT NULL COMMENT 'edition-specific notes',
  `is_archived`         TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'hidden everywhere; kept because orders refer to it',
  `created_by_store_id` INT UNSIGNED NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_isbn13` (`isbn13`),
  KEY `idx_book` (`book_id`),
  KEY `idx_publisher` (`publisher_id`),
  KEY `idx_owner` (`created_by_store_id`),
  CONSTRAINT `fk_edition_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_edition_publisher` FOREIGN KEY (`publisher_id`) REFERENCES `publishers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_edition_owner` FOREIGN KEY (`created_by_store_id`) REFERENCES `stores` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_mrp` CHECK (`mrp` >= 0),
  CONSTRAINT `chk_year` CHECK (`publication_year` IS NULL OR `publication_year` BETWEEN 1450 AND 2100),
  CONSTRAINT `chk_isbn` CHECK (`isbn13` IS NULL OR `isbn13` REGEXP '^97[89][0-9]{10}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `edition_images` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `edition_id` INT UNSIGNED NOT NULL,
  `image_path` VARCHAR(255) NULL COMMENT 'file under uploads/books',
  `image_url`  VARCHAR(2048) NULL COMMENT 'external link pasted by an admin',
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_edition_sort` (`edition_id`, `sort_order`, `id`),
  CONSTRAINT `fk_image_edition` FOREIGN KEY (`edition_id`) REFERENCES `book_editions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_image_source` CHECK ((`image_path` IS NULL) <> (`image_url` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- STORE LISTINGS — a store selling one edition.
-- Selling price is NOT stored: it is always  mrp − discount  (clamped at 0).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `store_listings` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_id`   INT UNSIGNED NOT NULL,
  `edition_id` INT UNSIGNED NOT NULL,
  `discount`   DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'rupees off the MRP',
  `stock`      INT UNSIGNED NOT NULL DEFAULT 0,
  `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_store_edition` (`store_id`, `edition_id`),
  KEY `idx_edition` (`edition_id`),
  KEY `idx_store_status` (`store_id`, `status`),
  CONSTRAINT `fk_listing_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_listing_edition` FOREIGN KEY (`edition_id`) REFERENCES `book_editions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_discount` CHECK (`discount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- ORDERS — totals are derived from order_items, never stored.
-- order_items keep the MRP and discount *at the time of sale* (historic fact).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_id`         INT UNSIGNED NOT NULL,
  `customer_id`      INT UNSIGNED NULL,
  `delivery_name`    VARCHAR(150) NOT NULL,
  `delivery_phone`   VARCHAR(20)  NOT NULL,
  `delivery_email`   VARCHAR(150) NULL,
  `delivery_address` TEXT NOT NULL,
  `status`           ENUM('pending','processing','shipped','completed','cancelled') NOT NULL DEFAULT 'pending',
  `access_token`     CHAR(32) NOT NULL,
  `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_access_token` (`access_token`),
  KEY `idx_store_status` (`store_id`, `status`, `created_at`),
  KEY `idx_customer` (`customer_id`),
  KEY `idx_phone` (`delivery_phone`),
  KEY `idx_created` (`created_at`),
  CONSTRAINT `fk_order_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_order_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_items` (
  `order_id`      INT UNSIGNED NOT NULL,
  `edition_id`    INT UNSIGNED NOT NULL,
  `quantity`      SMALLINT UNSIGNED NOT NULL,
  `unit_mrp`      DECIMAL(10,2) NOT NULL,
  `unit_discount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`order_id`, `edition_id`),
  KEY `idx_edition` (`edition_id`),
  CONSTRAINT `fk_item_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_item_edition` FOREIGN KEY (`edition_id`) REFERENCES `book_editions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `chk_qty` CHECK (`quantity` > 0),
  CONSTRAINT `chk_item_discount` CHECK (`unit_discount` >= 0 AND `unit_discount` <= `unit_mrp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Security & monitoring
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customer_otps` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `phone`      CHAR(10) NOT NULL,
  `otp_hash`   CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `is_used`    TINYINT(1) NOT NULL DEFAULT 0,
  `attempts`   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `ip`         VARCHAR(45) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_phone` (`phone`, `is_used`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_type`  ENUM('admin','store_admin','customer','guest','system') NOT NULL,
  `actor_id`    INT NULL,
  `actor_name`  VARCHAR(150) NULL,
  `store_id`    INT NULL,
  `action`      VARCHAR(60) NOT NULL,
  `entity_type` VARCHAR(40) NULL,
  `entity_id`   INT NULL,
  `description` VARCHAR(500) NULL,
  `meta`        TEXT NULL,
  `ip`          VARCHAR(45) NULL,
  `user_agent`  VARCHAR(255) NULL,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_actor` (`actor_type`, `actor_id`, `created_at`),
  KEY `idx_store` (`store_id`, `created_at`),
  KEY `idx_action` (`action`),
  KEY `idx_entity` (`entity_type`, `entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `access_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_type`  ENUM('admin','store_admin','customer','guest') NOT NULL,
  `actor_id`    INT NULL,
  `identifier`  VARCHAR(150) NULL,
  `event`       VARCHAR(40) NOT NULL,
  `success`     TINYINT(1) NOT NULL DEFAULT 0,
  `details`     VARCHAR(500) NULL,
  `ip`          VARCHAR(45) NULL,
  `user_agent`  VARCHAR(255) NULL,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_actor` (`actor_type`, `actor_id`),
  KEY `idx_event` (`event`, `created_at`),
  KEY `idx_ip` (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `page_views` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `area`        ENUM('admin','store_admin','public') NOT NULL,
  `actor_type`  ENUM('admin','store_admin','customer','guest') NOT NULL,
  `actor_id`    INT NULL,
  `store_id`    INT NULL,
  `visitor`     CHAR(16) NOT NULL,
  `method`      VARCHAR(8) NOT NULL,
  `path`        VARCHAR(255) NOT NULL,
  `query`       VARCHAR(500) NULL,
  `referrer`    VARCHAR(500) NULL,
  `status`      SMALLINT NOT NULL DEFAULT 200,
  `duration_ms` INT NULL,
  `ip`          VARCHAR(45) NULL,
  `user_agent`  VARCHAR(255) NULL,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_area_created` (`area`, `created_at`),
  KEY `idx_actor` (`actor_type`, `actor_id`, `created_at`),
  KEY `idx_store` (`store_id`, `created_at`),
  KEY `idx_path` (`path`(100)),
  KEY `idx_visitor` (`visitor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `rl_key`   CHAR(64) NOT NULL,
  `hits`     INT UNSIGNED NOT NULL DEFAULT 0,
  `reset_at` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`rl_key`),
  KEY `idx_reset` (`reset_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
