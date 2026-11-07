-- ForgeFitness database schema with rate limiting and account lockout.
CREATE DATABASE IF NOT EXISTS forge_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE forge_db;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(20) DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_users_lockout (email, locked_until)
) ENGINE=InnoDB;
