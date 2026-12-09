-- Run ONCE on an existing PUPFix database (phpMyAdmin > pupfix > Import).
-- Chair inventory per room, plus individually identified broken chairs with evidence.
USE pupfix;
SET NAMES utf8mb4;

-- One row per room. total_chairs is kept in sync with good + damaged + broken.
CREATE TABLE IF NOT EXISTS inventory_rooms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building VARCHAR(120) NOT NULL,
  room VARCHAR(120) NOT NULL,
  good_chairs INT UNSIGNED NOT NULL DEFAULT 0,
  damaged_chairs INT UNSIGNED NOT NULL DEFAULT 0,
  broken_chairs INT UNSIGNED NOT NULL DEFAULT 0,
  total_chairs INT UNSIGNED NOT NULL DEFAULT 0,
  inventory_date DATE NOT NULL,
  conducted_by VARCHAR(120) NOT NULL,
  remarks VARCHAR(500) NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_inv_room (building, room),
  INDEX idx_inv_building (building),
  CONSTRAINT fk_inv_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Each broken chair is its own record with a unique code, photo evidence and a verification status.
CREATE TABLE IF NOT EXISTS broken_chairs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chair_code VARCHAR(20) NOT NULL,
  chair_tag VARCHAR(60) NULL,
  building VARCHAR(120) NOT NULL,
  room VARCHAR(120) NOT NULL,
  reason VARCHAR(500) NOT NULL,
  photo VARCHAR(80) NOT NULL,
  reported_date DATE NOT NULL,
  status ENUM('Pending Verification','Verified','Rejected') NOT NULL DEFAULT 'Pending Verification',
  remarks VARCHAR(500) NULL,
  reported_by INT UNSIGNED NULL,
  verified_by INT UNSIGNED NULL,
  verified_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chair_code (chair_code),
  UNIQUE KEY uq_chair_tag (chair_tag),
  INDEX idx_bc_status (status),
  INDEX idx_bc_room (building, room),
  CONSTRAINT fk_bc_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_bc_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
