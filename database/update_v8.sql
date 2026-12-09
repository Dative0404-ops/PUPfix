-- Run ONCE on an existing PUPFix database (phpMyAdmin > pupfix > Import).
-- Classroom Facilities and Equipment Inventory: rooms, categories, item types,
-- per-room item records (good/damaged/broken/missing) and an audit trail.
-- Safe to run again: every statement is CREATE TABLE IF NOT EXISTS or INSERT IGNORE.
USE pupfix;
SET NAMES utf8mb4;

-- Room registry. Each classroom / room of the school is listed here.
CREATE TABLE IF NOT EXISTS rooms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building VARCHAR(100) NOT NULL DEFAULT '',
  name VARCHAR(100) NOT NULL,
  notes VARCHAR(255) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_room_building_name (building, name)
) ENGINE=InnoDB;

-- Inventory categories (Furniture, Electrical Equipment, ...).
CREATE TABLE IF NOT EXISTS inventory_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_inv_cat_name (name)
) ENGINE=InnoDB;

-- Item types inside a category (Student Chairs, Electric Fans, ...).
CREATE TABLE IF NOT EXISTS inventory_item_types (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_inv_type (category_id, name),
  INDEX idx_inv_type_cat (category_id),
  CONSTRAINT fk_inv_type_cat FOREIGN KEY (category_id) REFERENCES inventory_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One record per item type per room. total_qty is kept in sync with the four condition counts.
CREATE TABLE IF NOT EXISTS inventory_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  room_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  item_type_id INT UNSIGNED NOT NULL,
  item_name VARCHAR(100) NOT NULL,
  good_qty INT UNSIGNED NOT NULL DEFAULT 0,
  damaged_qty INT UNSIGNED NOT NULL DEFAULT 0,
  broken_qty INT UNSIGNED NOT NULL DEFAULT 0,
  missing_qty INT UNSIGNED NOT NULL DEFAULT 0,
  total_qty INT UNSIGNED NOT NULL DEFAULT 0,
  inventory_date DATE NOT NULL,
  conducted_by VARCHAR(120) NOT NULL,
  remarks VARCHAR(500) NULL,
  photo VARCHAR(80) NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_item_room_type (room_id, item_type_id),
  INDEX idx_item_cat (category_id),
  CONSTRAINT fk_item_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE RESTRICT,
  CONSTRAINT fk_item_cat FOREIGN KEY (category_id) REFERENCES inventory_categories(id) ON DELETE RESTRICT,
  CONSTRAINT fk_item_type FOREIGN KEY (item_type_id) REFERENCES inventory_item_types(id) ON DELETE RESTRICT,
  CONSTRAINT fk_item_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Audit trail: every add / update / delete keeps the previous and new quantities and condition.
CREATE TABLE IF NOT EXISTS inventory_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NULL,
  building VARCHAR(100) NOT NULL DEFAULT '',
  room VARCHAR(100) NOT NULL,
  item_name VARCHAR(100) NOT NULL,
  action ENUM('added','updated','deleted') NOT NULL,
  good_before INT UNSIGNED NULL, good_after INT UNSIGNED NULL,
  damaged_before INT UNSIGNED NULL, damaged_after INT UNSIGNED NULL,
  broken_before INT UNSIGNED NULL, broken_after INT UNSIGNED NULL,
  missing_before INT UNSIGNED NULL, missing_after INT UNSIGNED NULL,
  remarks VARCHAR(500) NOT NULL DEFAULT '',
  changed_by INT UNSIGNED NULL,
  changed_by_name VARCHAR(100) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_inv_hist_item (item_id, id),
  INDEX idx_inv_hist_created (created_at)
) ENGINE=InnoDB;

-- Category seeds.
INSERT IGNORE INTO inventory_categories (name, description, sort_order) VALUES
 ('Furniture','Chairs, tables, cabinets, shelves and boards',1),
 ('Electrical Equipment','Fans, lights, outlets, switches and air conditioners',2),
 ('Technology Equipment','Computers, monitors, projectors, TVs and printers',3),
 ('Room Fixtures','Doors, windows, locks, curtains, clocks and surfaces',4),
 ('Safety and Cleaning Equipment','Fire extinguishers, first aid, bins and cleaning tools',5);

-- Item type seeds (idempotent thanks to the unique key on category + name).
INSERT IGNORE INTO inventory_item_types (category_id, name)
SELECT c.id, t.name FROM inventory_categories c JOIN (
  SELECT 'Furniture' AS cat, 'Student Chairs' AS name UNION ALL
  SELECT 'Furniture','Student Tables' UNION ALL
  SELECT 'Furniture',"Teacher's Table" UNION ALL
  SELECT 'Furniture',"Teacher's Chair" UNION ALL
  SELECT 'Furniture','Cabinets' UNION ALL
  SELECT 'Furniture','Bookshelves' UNION ALL
  SELECT 'Furniture','Whiteboards' UNION ALL
  SELECT 'Furniture','Bulletin Boards' UNION ALL
  SELECT 'Electrical Equipment','Electric Fans' UNION ALL
  SELECT 'Electrical Equipment','Ceiling Fans' UNION ALL
  SELECT 'Electrical Equipment','Lights' UNION ALL
  SELECT 'Electrical Equipment','Electrical Outlets' UNION ALL
  SELECT 'Electrical Equipment','Switches' UNION ALL
  SELECT 'Electrical Equipment','Air Conditioners' UNION ALL
  SELECT 'Electrical Equipment','Extension Cords' UNION ALL
  SELECT 'Technology Equipment','Desktop Computers' UNION ALL
  SELECT 'Technology Equipment','Monitors' UNION ALL
  SELECT 'Technology Equipment','Laptops' UNION ALL
  SELECT 'Technology Equipment','Projectors' UNION ALL
  SELECT 'Technology Equipment','Televisions' UNION ALL
  SELECT 'Technology Equipment','Speakers' UNION ALL
  SELECT 'Technology Equipment','Printers' UNION ALL
  SELECT 'Room Fixtures','Doors' UNION ALL
  SELECT 'Room Fixtures','Windows' UNION ALL
  SELECT 'Room Fixtures','Door Locks' UNION ALL
  SELECT 'Room Fixtures','Curtains' UNION ALL
  SELECT 'Room Fixtures','Wall Clocks' UNION ALL
  SELECT 'Room Fixtures','Ceiling' UNION ALL
  SELECT 'Room Fixtures','Flooring' UNION ALL
  SELECT 'Room Fixtures','Walls' UNION ALL
  SELECT 'Safety and Cleaning Equipment','Fire Extinguishers' UNION ALL
  SELECT 'Safety and Cleaning Equipment','Emergency Lights' UNION ALL
  SELECT 'Safety and Cleaning Equipment','First Aid Kits' UNION ALL
  SELECT 'Safety and Cleaning Equipment','Trash Bins' UNION ALL
  SELECT 'Safety and Cleaning Equipment','Brooms' UNION ALL
  SELECT 'Safety and Cleaning Equipment','Mops' UNION ALL
  SELECT 'Safety and Cleaning Equipment','Cleaning Materials'
) t ON t.cat = c.name;
