-- Run ONCE (phpMyAdmin > pupfix > Import): repairman accounts and the confirmation flow.
USE pupfix;
ALTER TABLE users MODIFY COLUMN role ENUM('user','admin','technician') NOT NULL DEFAULT 'user';
ALTER TABLE technicians ADD COLUMN IF NOT EXISTS user_id INT UNSIGNED NULL AFTER id;
ALTER TABLE technicians ADD UNIQUE INDEX IF NOT EXISTS uq_tech_user (user_id);
ALTER TABLE technicians ADD CONSTRAINT fk_tech_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS status_updates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id INT UNSIGNED NOT NULL,
  technician_id INT UNSIGNED NOT NULL,
  proposed_status ENUM('In Progress','Completed') NOT NULL,
  note TEXT NULL,
  status ENUM('Pending','Confirmed','Rejected') NOT NULL DEFAULT 'Pending',
  admin_remarks VARCHAR(500) NULL,
  submitted_at DATETIME NOT NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  INDEX idx_req_status (request_id, status),
  CONSTRAINT fk_su_req FOREIGN KEY (request_id) REFERENCES repair_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_su_tech FOREIGN KEY (technician_id) REFERENCES technicians(id) ON DELETE CASCADE,
  CONSTRAINT fk_su_admin FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
