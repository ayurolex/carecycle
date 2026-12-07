-- ============================================================================
-- CareCycle – AI-Assisted Biomedical Waste Management System
-- MySQL Database Schema & Seed Data
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `carecycle`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `carecycle`;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(120) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'staff', 'driver') NOT NULL DEFAULT 'staff',
  `site_index` INT DEFAULT 0,
  `vehicle_no` VARCHAR(60) DEFAULT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sites` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(160) NOT NULL,
  `x` INT NOT NULL DEFAULT 50,
  `y` INT NOT NULL DEFAULT 50,
  `ok_count` INT NOT NULL DEFAULT 0,
  `total_count` INT NOT NULL DEFAULT 0,
  `city` VARCHAR(80) DEFAULT 'Bengaluru',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bins` (
  `id` VARCHAR(24) NOT NULL,
  `site_index` INT NOT NULL DEFAULT 0,
  `stream_key` VARCHAR(16) NOT NULL,
  `fill_level` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `fill_rate` DECIMAL(5,2) NOT NULL DEFAULT 1.00,
  `is_online` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `records` (
  `id` VARCHAR(24) NOT NULL,
  `site_index` INT NOT NULL DEFAULT 0,
  `stream_key` VARCHAR(16) NOT NULL,
  `weight_kg` DECIMAL(10,2) NOT NULL,
  `department` VARCHAR(100) DEFAULT 'General Ward',
  `notes` TEXT DEFAULT NULL,
  `image_data` LONGTEXT DEFAULT NULL,
  `stored_hours` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `is_done` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` VARCHAR(120) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pickups` (
  `id` VARCHAR(24) NOT NULL,
  `site_index` INT NOT NULL DEFAULT 0,
  `stream_key` VARCHAR(16) NOT NULL,
  `pickup_date` DATE NOT NULL,
  `time_slot` VARCHAR(50) DEFAULT '10:00 AM - 12:00 PM',
  `priority` ENUM('Normal', 'Urgent', 'Emergency') NOT NULL DEFAULT 'Normal',
  `estimated_kg` DECIMAL(10,2) NOT NULL DEFAULT 15.00,
  `collected_kg` DECIMAL(10,2) DEFAULT NULL,
  `status` ENUM('Pending', 'Accepted', 'In Progress', 'Collected', 'Completed', 'Rejected') NOT NULL DEFAULT 'Pending',
  `driver_name` VARCHAR(120) DEFAULT NULL,
  `vehicle_no` VARCHAR(60) DEFAULT NULL,
  `manifest_no` VARCHAR(60) DEFAULT NULL,
  `certificate_no` VARCHAR(60) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `incidents` (
  `id` VARCHAR(24) NOT NULL,
  `site_index` INT NOT NULL DEFAULT 0,
  `title` VARCHAR(180) NOT NULL,
  `severity` ENUM('Low', 'Medium', 'High', 'Critical') NOT NULL DEFAULT 'Medium',
  `description` TEXT NOT NULL,
  `status` ENUM('Open', 'Resolved') NOT NULL DEFAULT 'Open',
  `reported_by` VARCHAR(120) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `activity` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor` VARCHAR(120) NOT NULL,
  `role` VARCHAR(30) DEFAULT NULL,
  `action` VARCHAR(120) NOT NULL,
  `details` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `app_state` (
  `state_key` VARCHAR(64) NOT NULL,
  `state_json` LONGTEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`state_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
