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

-- Forge Fitness demo fixture data
-- Generated from the supplied schema.sql.
-- All names, email addresses, IP addresses, ciphertexts, and hashes below are
-- fake demonstration data. Replace the example.test emails privately with
-- inboxes you can open on demo day. No real passwords or secret keys appear here.
-- The three demo password values are intentionally NOT written in this dump;
-- keep known demo credentials in a private instructor-approved record.

SET FOREIGN_KEY_CHECKS = 0;

INSERT INTO users
(id_number, first_name, middle_name, family_name, name_ext, birthdate,
 purok_street, barangay, municipality, province, country, zip_code, email,
 username, password_hash, emergency_contact_enc, fitness_goal, start_date,
 medical_notes_enc, role, is_verified, consent_at, created_at)
VALUES
('2026-0001', 'Jonafe', NULL, 'Montalban', NULL, '2000-04-12',
 'Purok 1 Main Street', 'San Roque', 'Butuan', 'Agusan Del Norte', 'Philippines', '8600',
 'jonafe1', '$2b$12$moHRZD9irKfGWZLk3bLqq.ekXJ/ShOlfHLgwXZ6ooWI3IbbEsuXMq', 'Rk9SR0UtREVNTy1FTkNSWVBURUQtMDE=', 'General Fitness', '2026-12-05',
 'Rk9SR0UtREVNTy1FTkNSWVBURUQtTUVEMDE=', 'member', 1, '2026-12-01 09:00:00', '2026-12-01 09:00:00'),
('2026-0002', 'Maria', 'Santos', 'Reyes', NULL, '1998-08-21',
 'Purok 2 Riverside', 'Dagohoy', 'Butuan', 'Agusan Del Norte', 'Philippines', '8600',
 'maria02', '$2b$12$moHRZD9irKfGWZLk3bLqq.ekXJ/ShOlfHLgwXZ6ooWI3IbbEsuXMq', 'Rk9SR0UtREVNTy1FTkNSWVBURUQtMDI=', 'Build Muscle', '2026-12-06',
 'Rk9SR0UtREVNTy1FTkNSWVBURUQtTUVEMDI=', 'member', 1, '2026-12-01 09:05:00', '2026-12-01 09:05:00'),
('2026-0003', 'Admin', NULL, 'User', NULL, '1990-02-10',
 'Admin Office', 'San Roque', 'Butuan', 'Agusan Del Norte', 'Philippines', '8600',
 'admin01', '$2b$12$moHRZD9irKfGWZLk3bLqq.ekXJ/ShOlfHLgwXZ6ooWI3IbbEsuXMq', 'Rk9SR0UtREVNTy1FTkNSWVBURUQtMDM=', 'General Fitness', '2026-12-01',
 NULL, 'admin', 1, '2026-12-01 08:00:00', '2026-12-01 08:00:00');

INSERT INTO auth_answers (user_id, question_no, answer_hash) VALUES
('2026-0001', 8, '$2b$12$izwh4cvqwUn3ItqgQ8ouV.T1KJ9pAn4maQx0F6U396q5N9.Q9pLXi'),
('2026-0001', 3, '$2b$12$AMcAOhfi6aGJe35PmVgrVuJSklv69glY61uBNR54YmCPzqQTJxC4C'),
('2026-0001', 5, '$2b$12$ZVhnQ72dSun8uE9eYRRkaukauAUdYWNsrXN2xwOkyhkqi4dpShQNa'),
('2026-0002', 8, '$2b$12$izwh4cvqwUn3ItqgQ8ouV.T1KJ9pAn4maQx0F6U396q5N9.Q9pLXi'),
('2026-0002', 3, '$2b$12$AMcAOhfi6aGJe35PmVgrVuJSklv69glY61uBNR54YmCPzqQTJxC4C'),
('2026-0002', 5, '$2b$12$ZVhnQ72dSun8uE9eYRRkaukauAUdYWNsrXN2xwOkyhkqi4dpShQNa'),
('2026-0003', 8, '$2b$12$izwh4cvqwUn3ItqgQ8ouV.T1KJ9pAn4maQx0F6U396q5N9.Q9pLXi'),
('2026-0003', 3, '$2b$12$AMcAOhfi6aGJe35PmVgrVuJSklv69glY61uBNR54YmCPzqQTJxC4C'),
('2026-0003', 5, '$2b$12$ZVhnQ72dSun8uE9eYRRkaukauAUdYWNsrXN2xwOkyhkqi4dpShQNa');

INSERT INTO otps (user_id, purpose, otp_hash, expires_at, attempts, status, created_at) VALUES
('2026-0001', 'register', '$2b$12$Jb5XYM7P26kpLCYfK6G8G.2UshMA8ODAJPFvn5AGM5.ZiHuts1wlK', '2026-12-01 09:04:00', 0, 'used', '2026-12-01 09:00:00'),
('2026-0001', 'login',    '$2b$12$Jb5XYM7P26kpLCYfK6G8G.2UshMA8ODAJPFvn5AGM5.ZiHuts1wlK', '2026-12-04 09:04:00', 1, 'cancelled', '2026-12-04 09:00:00'),
('2026-0002', 'reset',    '$2b$12$Jb5XYM7P26kpLCYfK6G8G.2UshMA8ODAJPFvn5AGM5.ZiHuts1wlK', '2026-12-04 09:10:00', 0, 'used', '2026-12-04 09:06:00');

INSERT INTO login_lockouts (username_key, failed_attempts, locked_until, updated_at) VALUES
('locked.demo', 3, '2026-12-04 09:24:00', '2026-12-04 09:23:00'),
('admin01', 0, NULL, '2026-12-04 09:00:00');

INSERT INTO ip_blocks (ip_address, blocked_until, created_at) VALUES
('192.0.2.10', '2026-12-04 09:35:00', '2026-12-04 09:25:00'),
('192.0.2.11', '2026-12-04 09:45:00', '2026-12-04 09:35:00');

INSERT INTO password_history (user_id, password_hash, created_at) VALUES
('2026-0001', '$2b$12$BuNFu76gN5rXmqBvEbxpDuHr.brXmDv2C6xUwojqwE9z5TdAu5Lni', '2026-11-01 09:00:00'),
('2026-0001', '$2b$12$ms/c6mjewZSrvh8a4LRZFeB06UMWgmXvkNf3DFyTpx1tXGohrGv86',  '2026-11-20 09:00:00'),
('2026-0001', '$2b$12$moHRZD9irKfGWZLk3bLqq.ekXJ/ShOlfHLgwXZ6ooWI3IbbEsuXMq',   '2026-12-01 09:00:00'),
('2026-0002', '$2b$12$ms/c6mjewZSrvh8a4LRZFeB06UMWgmXvkNf3DFyTpx1tXGohrGv86',  '2026-11-20 09:05:00'),
('2026-0002', '$2b$12$moHRZD9irKfGWZLk3bLqq.ekXJ/ShOlfHLgwXZ6ooWI3IbbEsuXMq',   '2026-12-01 09:05:00'),
('2026-0003', '$2b$12$moHRZD9irKfGWZLk3bLqq.ekXJ/ShOlfHLgwXZ6ooWI3IbbEsuXMq',   '2026-12-01 08:00:00');

INSERT INTO activity_log
(event_type, username_typed, user_id, ip_address, user_agent, details, created_at) VALUES
('REGISTERED', 'jonafe1', '2026-0001', '192.0.2.10', 'Demo Browser/1.0', 'Demo registration saved', '2026-12-01 09:00:00'),
('ACCOUNT_VERIFIED', 'jonafe1', '2026-0001', '192.0.2.10', 'Demo Browser/1.0', 'Registration OTP accepted', '2026-12-01 09:01:00'),
('LOGIN_SUCCESS', 'jonafe1', '2026-0001', '192.0.2.10', 'Demo Browser/1.0', 'Password and OTP accepted', '2026-12-04 08:30:00'),
('LOGIN_FAILED', 'locked.demo', NULL, '192.0.2.10', 'Demo Browser/1.0', 'Invalid username or password', '2026-12-04 09:20:00'),
('LOGIN_FAILED', 'locked.demo', NULL, '192.0.2.10', 'Demo Browser/1.0', 'Invalid username or password', '2026-12-04 09:21:00'),
('LOGIN_FAILED', 'locked.demo', NULL, '192.0.2.10', 'Demo Browser/1.0', 'Invalid username or password', '2026-12-04 09:23:00'),
('LOCKOUT_TIER_1', 'locked.demo', NULL, '192.0.2.10', 'Demo Browser/1.0', 'failures=3, locked 24s', '2026-12-04 09:23:00'),
('OTP_SENT', 'jonafe1', '2026-0001', '192.0.2.10', 'Demo Browser/1.0', 'login', '2026-12-04 08:31:00'),
('CAPTCHA_FAILED', 'locked.demo', NULL, '192.0.2.10', 'Demo Browser/1.0', 'login.php', '2026-12-04 09:19:00'),
('ADMIN_VIEWED_DASHBOARD', 'admin01', '2026-0003', '192.0.2.12', 'Demo Browser/1.0', 'dashboard opened', '2026-12-04 09:40:00'),
('ADMIN_ACCESS_DENIED', 'jonafe1', '2026-0001', '192.0.2.10', 'Demo Browser/1.0', 'dashboard access refused', '2026-12-04 09:42:00'),
('PASSWORD_CHANGED', 'maria02', '2026-0002', '192.0.2.11', 'Demo Browser/1.0', 'password changed', '2026-12-04 09:10:00');

INSERT INTO security_flags (pattern, target, severity, details, flag_date, created_at) VALUES
('IP over threshold', '192.0.2.10', 'HIGH', '15 failures, 4 usernames', '2026-12-04', '2026-12-04 09:30:00'),
('Account targeted', 'jonafe1', 'MED', 'failures from 3 IPs', '2026-12-04', '2026-12-04 09:31:00'),
('Off-hours log-in', 'maria02', 'LOW', 'log-in at 02:15 AM', '2026-12-04', '2026-12-04 09:32:00');

INSERT INTO memberships (user_id, plan_name, monthly_fee, next_due_date) VALUES
('2026-0001', 'General Fitness Monthly', 1200.00, '2027-01-05'),
('2026-0002', 'Build Muscle Monthly', 1500.00, '2027-01-06');

INSERT INTO payments (user_id, amount, paid_at) VALUES
('2026-0001', 1200.00, '2026-12-01'),
('2026-0002', 1500.00, '2026-12-01'),
('2026-0001', 1200.00, '2026-11-01');

SET FOREIGN_KEY_CHECKS = 1;
