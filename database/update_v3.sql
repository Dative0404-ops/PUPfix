-- Run ONCE on an existing PUPFix database (phpMyAdmin > pupfix > Import).
USE pupfix;
ALTER TABLE users ADD COLUMN IF NOT EXISTS student_id VARCHAR(20) NULL AFTER email;
ALTER TABLE users ADD UNIQUE INDEX IF NOT EXISTS uq_student_id (student_id);

CREATE TABLE IF NOT EXISTS enrolled_students (
  student_id VARCHAR(20) PRIMARY KEY,
  full_name VARCHAR(100) NULL,
  added_at DATETIME NOT NULL
) ENGINE=InnoDB;
