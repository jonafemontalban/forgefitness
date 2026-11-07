-- Forge Fitness - IT 107 Final Laboratory Project
-- WARNING: this DROPS the old tables. Back up first if needed.

CREATE DATABASE IF NOT EXISTS forge_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE forge_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS payments, memberships, password_history, auth_answers,
  otps, login_lockouts, ip_blocks, security_flags, activity_log, users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id_number             CHAR(9)      NOT NULL PRIMARY KEY,
  first_name            VARCHAR(40)  NOT NULL,
  middle_name           VARCHAR(40)  NULL,
  family_name           VARCHAR(40)  NOT NULL,
  name_ext              VARCHAR(10)  NULL,
  birthdate             DATE         NOT NULL,
  purok_street          VARCHAR(50)  NOT NULL,
  barangay              VARCHAR(50)  NOT NULL,
  municipality          VARCHAR(50)  NOT NULL,
  province              VARCHAR(50)  NOT NULL,
  country               VARCHAR(50)  NOT NULL,
  zip_code              CHAR(4)      NOT NULL,
  email                 VARCHAR(100) NOT NULL UNIQUE,
  username              VARCHAR(30)  NOT NULL UNIQUE,
  password_hash         VARCHAR(255) NOT NULL,
  emergency_contact_enc TEXT         NOT NULL,
  fitness_goal          VARCHAR(30)  NOT NULL,
  start_date            DATE         NOT NULL,
  medical_notes_enc     TEXT         NULL,
  role                  ENUM('member','admin') NOT NULL DEFAULT 'member',
  is_verified           TINYINT(1)   NOT NULL DEFAULT 0,
  consent_at            DATETIME     NOT NULL,
  created_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE auth_answers (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     CHAR(9)      NOT NULL,
  question_no TINYINT UNSIGNED NOT NULL,
  answer_hash VARCHAR(255) NOT NULL,
  UNIQUE KEY uq_user_q (user_id, question_no),
  FOREIGN KEY (user_id) REFERENCES users(id_number) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE otps (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    CHAR(9)  NOT NULL,
  purpose    ENUM('register','login','reset') NOT NULL,
  otp_hash   VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  status     ENUM('active','used','cancelled') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  INDEX idx_otp_lookup (user_id, purpose, status),
  FOREIGN KEY (user_id) REFERENCES users(id_number) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Keyed by the username TYPED, so it works for non-existent users too
-- (prevents username enumeration, protection 4).
CREATE TABLE login_lockouts (
  username_key    VARCHAR(100) NOT NULL PRIMARY KEY,
  failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
  locked_until    DATETIME NULL,
  updated_at      DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE ip_blocks (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_address    VARCHAR(45) NOT NULL,
  blocked_until DATETIME NOT NULL,
  created_at    DATETIME NOT NULL,
  INDEX idx_ip (ip_address, blocked_until)
) ENGINE=InnoDB;

CREATE TABLE password_history (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       CHAR(9) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    DATETIME NOT NULL,
  INDEX idx_hist (user_id, id),
  FOREIGN KEY (user_id) REFERENCES users(id_number) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Append-only. No FK on purpose: attackers' rows must be kept.
CREATE TABLE activity_log (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_type     VARCHAR(40)  NOT NULL,
  username_typed VARCHAR(255) NULL,
  user_id        CHAR(9) NULL,
  ip_address     VARCHAR(45)  NOT NULL,
  user_agent     VARCHAR(255) NULL,
  details        VARCHAR(500) NULL,
  created_at     DATETIME NOT NULL,
  INDEX idx_log_time (created_at),
  INDEX idx_log_type (event_type, created_at),
  INDEX idx_log_ip (ip_address, created_at)
) ENGINE=InnoDB;

CREATE TABLE security_flags (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pattern    VARCHAR(40)  NOT NULL,
  target     VARCHAR(255) NOT NULL,
  severity   ENUM('HIGH','MED','LOW') NOT NULL,
  details    VARCHAR(255) NULL,
  flag_date  DATE NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_flag (pattern, target, flag_date)
) ENGINE=InnoDB;

CREATE TABLE memberships (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       CHAR(9) NOT NULL UNIQUE,
  plan_name     VARCHAR(100) NOT NULL,
  monthly_fee   DECIMAL(10,2) NOT NULL,
  next_due_date DATE NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id_number) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payments (
  id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id CHAR(9) NOT NULL,
  amount  DECIMAL(10,2) NOT NULL,
  paid_at DATE NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id_number) ON DELETE CASCADE
) ENGINE=InnoDB;