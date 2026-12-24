-- =====================================================================
-- RideMatch - Shared Database Schema
-- Passenger and Driver Ride-Hailing Platform
-- Compatible with MySQL 8 / MariaDB (XAMPP Default)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `ridematch` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ridematch`;

-- Drop existing tables in reverse order of foreign key dependencies
DROP TABLE IF EXISTS `allocation_log`;
DROP TABLE IF EXISTS `ride_events`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `rides`;
DROP TABLE IF EXISTS `zones`;
DROP TABLE IF EXISTS `drivers`;
DROP TABLE IF EXISTS `users`;

-- 1. Users Table (Passengers, Drivers, Admins)
CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `role` ENUM('passenger', 'driver', 'admin') NOT NULL DEFAULT 'passenger',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_users_role` (`role`),
    INDEX `idx_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Drivers Profile & Telemetry Table
CREATE TABLE `drivers` (
    `user_id` INT PRIMARY KEY,
    `vehicle_model` VARCHAR(100) NOT NULL,
    `plate` VARCHAR(20) NOT NULL UNIQUE,
    `vehicle_type` ENUM('bike', 'auto', 'cab', 'suv') NOT NULL DEFAULT 'cab',
    `status` ENUM('offline', 'available', 'busy') NOT NULL DEFAULT 'offline',
    `lat` DECIMAL(10, 7) NOT NULL,
    `lng` DECIMAL(10, 7) NOT NULL,
    `rating` DECIMAL(3, 2) NOT NULL DEFAULT 5.00,
    `acceptance_rate` DECIMAL(5, 2) NOT NULL DEFAULT 100.00,
    `rides_today` INT NOT NULL DEFAULT 0,
    `last_ride_end` DATETIME NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_drivers_status` (`status`),
    INDEX `idx_drivers_coords` (`lat`, `lng`),
    INDEX `idx_drivers_vehicle_type` (`vehicle_type`),
    CONSTRAINT `fk_drivers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2b. Fare Rates Table (Vehicle Types & Base Pricing)
CREATE TABLE IF NOT EXISTS `fare_rates` (
    `vehicle_type` ENUM('bike', 'auto', 'cab', 'suv') PRIMARY KEY,
    `base_fare` DECIMAL(8, 2) NOT NULL,
    `per_km` DECIMAL(8, 2) NOT NULL,
    `per_min` DECIMAL(8, 2) NOT NULL,
    `capacity` INT NOT NULL,
    `icon` VARCHAR(50) NOT NULL,
    `label` VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Zones Table (Grid Partitioning for Mysuru)
CREATE TABLE `zones` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `min_lat` DECIMAL(10, 7) NOT NULL,
    `max_lat` DECIMAL(10, 7) NOT NULL,
    `min_lng` DECIMAL(10, 7) NOT NULL,
    `max_lng` DECIMAL(10, 7) NOT NULL,
    INDEX `idx_zones_coords` (`min_lat`, `max_lat`, `min_lng`, `max_lng`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Rides Table
CREATE TABLE `rides` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `passenger_id` INT NOT NULL,
    `driver_id` INT NULL,
    `pickup_lat` DECIMAL(10, 7) NOT NULL,
    `pickup_lng` DECIMAL(10, 7) NOT NULL,
    `pickup_text` VARCHAR(255) NOT NULL,
    `drop_lat` DECIMAL(10, 7) NOT NULL,
    `drop_lng` DECIMAL(10, 7) NOT NULL,
    `drop_text` VARCHAR(255) NOT NULL,
    `distance_km` DECIMAL(8, 2) NOT NULL,
    `fare` DECIMAL(10, 2) NOT NULL,
    `surge_multiplier` DECIMAL(4, 2) NOT NULL DEFAULT 1.00,
    `pickup_eta_min` INT NOT NULL DEFAULT 5,
    `trip_eta_min` INT NOT NULL DEFAULT 15,
    `status` ENUM('requested', 'accepted', 'arriving', 'ongoing', 'completed', 'cancelled') NOT NULL DEFAULT 'requested',
    `vehicle_type` ENUM('bike', 'auto', 'cab', 'suv') NOT NULL DEFAULT 'cab',
    `is_pooled` TINYINT NOT NULL DEFAULT 0,
    `pool_id` INT NULL,
    `pickup_zone_id` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_rides_status` (`status`),
    INDEX `idx_rides_passenger` (`passenger_id`),
    INDEX `idx_rides_driver` (`driver_id`),
    INDEX `idx_rides_created` (`created_at`),
    INDEX `idx_rides_pickup_zone` (`pickup_zone_id`),
    CONSTRAINT `fk_rides_passenger` FOREIGN KEY (`passenger_id`) REFERENCES `users` (`id`),
    CONSTRAINT `fk_rides_driver` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`),
    CONSTRAINT `fk_rides_zone` FOREIGN KEY (`pickup_zone_id`) REFERENCES `zones` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Ride Events Table (Audit & Timeline)
CREATE TABLE `ride_events` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `ride_id` INT NOT NULL,
    `event_type` VARCHAR(50) NOT NULL,
    `message` TEXT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_events_ride` (`ride_id`),
    CONSTRAINT `fk_events_ride` FOREIGN KEY (`ride_id`) REFERENCES `rides` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Allocation Log Table (Fairness & Ranking Audit)
CREATE TABLE `allocation_log` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `ride_id` INT NOT NULL,
    `driver_id` INT NOT NULL,
    `distance_km` DECIMAL(8, 2) NOT NULL,
    `eta_min` DECIMAL(8, 2) NOT NULL,
    `workload_score` DECIMAL(6, 4) NOT NULL,
    `acceptance_score` DECIMAL(6, 4) NOT NULL,
    `idle_score` DECIMAL(6, 4) NOT NULL,
    `total_score` DECIMAL(6, 4) NOT NULL,
    `selected` TINYINT NOT NULL DEFAULT 0,
    INDEX `idx_alloc_ride` (`ride_id`),
    INDEX `idx_alloc_driver` (`driver_id`),
    CONSTRAINT `fk_alloc_ride` FOREIGN KEY (`ride_id`) REFERENCES `rides` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_alloc_driver` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Notifications Table
CREATE TABLE `notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `ride_id` INT NULL,
    `message` TEXT NOT NULL,
    `is_read` TINYINT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_notif_user` (`user_id`, `is_read`),
    CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_notif_ride` FOREIGN KEY (`ride_id`) REFERENCES `rides` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
