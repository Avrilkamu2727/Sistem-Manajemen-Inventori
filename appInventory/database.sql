-- MariaDB schema for Inventory App
-- Import this into your MariaDB (create database app_inventory; use app_inventory; then source this file)
-- 
-- This file includes all schema definitions and migrations:
-- - Base tables (roles, users, items, etc.)
-- - Purchase Requests and Purchase Orders
-- - Payment tracking fields (payment_status, paid_amount, paid_at)
-- - Manager role
-- - Cancelled status for Purchase Requests
--
-- For existing databases, you can run individual ALTER statements if needed,
-- but this file can be used to create a fresh database with all features.

SET NAMES utf8mb4;
SET time_zone = '+07:00';

CREATE TABLE IF NOT EXISTS roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO roles (id, name) VALUES
  (1, 'Admin'),
  (2, 'Finance'),
  (3, 'Storage'),
  (4, 'Manager');

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  full_name VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role_id INT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- default admin password: admin123
-- bcrypt hash for 'admin123' (cost 10) generated separately
INSERT IGNORE INTO users (id, username, full_name, password_hash, role_id, is_active) VALUES
  (1, 'admin', 'Administrator', '$2y$10$wdJQwIYkyo28kYtO3xH9EOE2d1z0F0T2uQ3V4m7kGzQKbu7i7G3ru', 1, 1);

CREATE TABLE IF NOT EXISTS categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO categories (name) VALUES
  ('Beverages & Juice'),
  ('Cleaning Material'),
  ('Dry Goods'),
  ('Stationery'),
  ('Maintenance'),
  ('Others');

CREATE TABLE IF NOT EXISTS suppliers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  contact VARCHAR(150) NULL,
  phone VARCHAR(50) NULL,
  address TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  department VARCHAR(100) NULL,
  contact VARCHAR(150) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(100) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  category_id INT NULL,
  supplier_id INT NULL,
  unit VARCHAR(50) NOT NULL DEFAULT 'pcs',
  price DECIMAL(15,2) NOT NULL DEFAULT 0,
  stock_min INT NOT NULL DEFAULT 0,
  expire_at DATE NULL,
  FOREIGN KEY (category_id) REFERENCES categories(id),
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Units master
CREATE TABLE IF NOT EXISTS units (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO units (code, name) VALUES
  ('BTL', 'Bottle'),
  ('Pack', 'Pack'),
  ('Kg', 'Kilogram'),
  ('Pcs', 'Pieces'),
  ('Box', 'Box');

CREATE TABLE IF NOT EXISTS item_movements (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  type ENUM('IN','OUT') NOT NULL,
  qty INT NOT NULL,
  ref_no VARCHAR(100) NULL,
  notes VARCHAR(255) NULL,
  supplier_id INT NULL,
  customer_id INT NULL,
  moved_by INT NULL,
  moved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES items(id),
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (moved_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  movement_id BIGINT NULL,
  customer_id INT NULL,
  amount DECIMAL(15,2) NOT NULL,
  status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
  method VARCHAR(50) NULL,
  invoice_no VARCHAR(100) NULL,
  paid_at DATETIME NULL,
  notes VARCHAR(255) NULL,
  created_by INT NULL,
  FOREIGN KEY (movement_id) REFERENCES item_movements(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS approvals (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  movement_id BIGINT NOT NULL,
  requested_by INT NULL,
  approved_by INT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  remarks VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  approved_at DATETIME NULL,
  FOREIGN KEY (movement_id) REFERENCES item_movements(id),
  FOREIGN KEY (requested_by) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(50) NOT NULL,
  details TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Stock view
DROP VIEW IF EXISTS v_item_stock;
CREATE VIEW v_item_stock AS
SELECT i.id AS item_id,
       i.sku,
       i.name,
       IFNULL(SUM(CASE WHEN m.type='IN' THEN m.qty ELSE -m.qty END),0) AS stock
FROM items i
LEFT JOIN item_movements m ON m.item_id = i.id
GROUP BY i.id, i.sku, i.name;


-- Purchase Requests
CREATE TABLE IF NOT EXISTS purchase_requests (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  pr_no VARCHAR(50) NOT NULL UNIQUE,
  pr_date DATE NOT NULL,
  title_note VARCHAR(150) NULL,
  issued_for VARCHAR(100) NULL,
  delivery_date DATE NULL,
  location VARCHAR(150) NULL,
  status ENUM('draft','approved','converted','cancelled') NOT NULL DEFAULT 'draft',
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_request_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  pr_id BIGINT NOT NULL,
  stock_code VARCHAR(100) NOT NULL,
  stock_name VARCHAR(200) NOT NULL,
  category VARCHAR(150) NULL,
  unit VARCHAR(50) NOT NULL,
  quantity INT NOT NULL,
  price DECIMAL(15,2) NOT NULL DEFAULT 0,
  total DECIMAL(15,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (pr_id) REFERENCES purchase_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Purchase Orders
CREATE TABLE IF NOT EXISTS purchase_orders (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  po_no VARCHAR(50) NOT NULL UNIQUE,
  pr_no VARCHAR(50) NOT NULL,
  supplier VARCHAR(200) NOT NULL,
  location VARCHAR(150) NULL,
  order_date DATE NOT NULL,
  delivery_date DATE NULL,
  due_date DATE NULL,
  notes TEXT NULL,
  status ENUM('pending','approved','completed','cancelled') NOT NULL DEFAULT 'pending',
  payment_status ENUM('unpaid','paid','partial') NOT NULL DEFAULT 'unpaid',
  grand_total DECIMAL(15,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  paid_at DATETIME NULL,
  cancellation_reason TEXT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_pr_no (pr_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_order_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  po_id BIGINT NOT NULL,
  stock_code VARCHAR(100) NOT NULL,
  stock_name VARCHAR(200) NOT NULL,
  category VARCHAR(150) NULL,
  unit VARCHAR(50) NOT NULL,
  quantity INT NOT NULL,
  price DECIMAL(15,2) NOT NULL DEFAULT 0,
  total DECIMAL(15,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migrations for existing databases
-- Update purchase_requests status enum to include 'cancelled' if not already present
ALTER TABLE purchase_requests MODIFY COLUMN status ENUM('draft','approved','converted','cancelled') NOT NULL DEFAULT 'draft';

-- Ensure required categories exist (for existing databases)
INSERT IGNORE INTO categories (name) VALUES
  ('Beverages & Juice'),
  ('Cleaning Material'),
  ('Dry Goods'),
  ('Stationery'),
  ('Maintenance'),
  ('Others');

-- Migration: Remove deprecated categories safely
-- First, update all items using deprecated categories to "Others" category
-- Then delete the deprecated categories
-- This prevents foreign key constraint errors

-- Ensure "Others" category exists
INSERT IGNORE INTO categories (name) VALUES ('Others');

-- Get "Others" category ID
SET @others_category_id = (SELECT id FROM categories WHERE name = 'Others' LIMIT 1);

-- Update items with deprecated categories to "Others"
-- Using temporary table to avoid subquery issues in UPDATE
CREATE TEMPORARY TABLE IF NOT EXISTS temp_deprecated_categories AS
SELECT id FROM categories 
WHERE name IN (
    'Fresh Fruits & Vegetables',
    'Bakery',
    'Electronics',
    'Fish & Shell Fish',
    'Poultry',
    'Uniform & Safety Shoes'
);

UPDATE items 
SET category_id = @others_category_id 
WHERE category_id IN (SELECT id FROM temp_deprecated_categories);

DROP TEMPORARY TABLE IF EXISTS temp_deprecated_categories;

-- Delete deprecated categories (now safe because no items reference them)
DELETE FROM categories 
WHERE name IN (
    'Fresh Fruits & Vegetables',
    'Bakery',
    'Electronics',
    'Fish & Shell Fish',
    'Poultry',
    'Uniform & Safety Shoes'
);

-- Migration: Add code column to suppliers table (for existing databases)
ALTER TABLE suppliers ADD COLUMN IF NOT EXISTS code VARCHAR(50) NULL UNIQUE AFTER id;

-- Migration: Add cancellation_reason column to purchase_orders table (for existing databases)
ALTER TABLE purchase_orders ADD COLUMN IF NOT EXISTS cancellation_reason TEXT NULL AFTER paid_at;

