-- Run ONCE on an existing PUPFix database (phpMyAdmin > pupfix > Import). XAMPP's MariaDB supports IF NOT EXISTS.
USE pupfix;
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS avatar VARCHAR(80) NULL AFTER phone,
  ADD COLUMN IF NOT EXISTS bio VARCHAR(255) NULL AFTER avatar,
  ADD COLUMN IF NOT EXISTS name_changed_at DATETIME NULL AFTER bio;

CREATE TABLE IF NOT EXISTS profile_changes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  field ENUM('name','email') NOT NULL,
  old_value VARCHAR(150) NOT NULL,
  new_value VARCHAR(150) NOT NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_user_field (user_id, field),
  CONSTRAINT fk_pc_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_token (token_hash),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
