-- =====================================================================
-- RideMatch - Phase 6: AI Predictive Demand Forecasting & Zone Intelligence
-- Safe to re-run multiple times
-- =====================================================================

USE `ridematch`;

-- 1. Enhance zones table with center coordinates if not present
SET @col_center_lat = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND COLUMN_NAME = 'center_lat');
SET @sql_center_lat = IF(@col_center_lat = 0, 'ALTER TABLE `zones` ADD COLUMN `center_lat` DECIMAL(10, 7) NULL AFTER `max_lat`', 'SELECT 1');
PREPARE stmt1 FROM @sql_center_lat; EXECUTE stmt1; DEALLOCATE PREPARE stmt1;

SET @col_center_lng = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND COLUMN_NAME = 'center_lng');
SET @sql_center_lng = IF(@col_center_lng = 0, 'ALTER TABLE `zones` ADD COLUMN `center_lng` DECIMAL(10, 7) NULL AFTER `max_lng`', 'SELECT 1');
PREPARE stmt2 FROM @sql_center_lng; EXECUTE stmt2; DEALLOCATE PREPARE stmt2;

-- Update Zone Names & Precompute Center Coordinates
UPDATE `zones` SET `name` = 'Saraswathipuram / Bogadi', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 1;
UPDATE `zones` SET `name` = 'Kuvempunagar / Ramakrishnanagar', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 2;
UPDATE `zones` SET `name` = 'J.P. Nagar / Vidyaranyapuram', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 3;
UPDATE `zones` SET `name` = 'Chamundi Hill / Lalitha Mahal', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 4;
UPDATE `zones` SET `name` = 'Gokulam / Jayalakshmipuram', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 5;
UPDATE `zones` SET `name` = 'Railway Station / Yadavagiri', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 6;
UPDATE `zones` SET `name` = 'Mysore Palace / Central Bus Stand', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 7;
UPDATE `zones` SET `name` = 'Mysore Zoo / Karanji Lake', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 8;
UPDATE `zones` SET `name` = 'Hebbal Industrial / Infosys', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 9;
UPDATE `zones` SET `name` = 'Bannimantap / Bamboo Bazaar', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 10;
UPDATE `zones` SET `name` = 'Mandi Mohalla / N.R. Mohalla', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 11;
UPDATE `zones` SET `name` = 'Ring Road North / Kesare', `center_lat` = (min_lat + max_lat)/2, `center_lng` = (min_lng + max_lng)/2 WHERE `id` = 12;

-- 2. Historical & Real-time Demand Collection Table
CREATE TABLE IF NOT EXISTS `demand_history` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `zone_id` INT NOT NULL,
    `recorded_at` DATETIME NOT NULL,
    `day_of_week` TINYINT NOT NULL COMMENT '0=Sunday, 1=Monday... 6=Saturday',
    `hour` TINYINT NOT NULL COMMENT '0-23',
    `minute` TINYINT NOT NULL COMMENT '0-59',
    `ride_requests` INT NOT NULL DEFAULT 0,
    `available_drivers` INT NOT NULL DEFAULT 0,
    `weather` VARCHAR(30) NOT NULL DEFAULT 'clear',
    `is_simulated` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1=Simulated training data, 0=Real telemetry',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_dh_zone_time` (`zone_id`, `recorded_at`),
    INDEX `idx_dh_temporal` (`day_of_week`, `hour`, `minute`),
    CONSTRAINT `fk_dh_zone` FOREIGN KEY (`zone_id`) REFERENCES `zones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. AI Zone Demand Forecasts Table (Current AI Inference Cache & Surge Multipliers)
CREATE TABLE IF NOT EXISTS `zone_demand_forecasts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `zone_id` INT NOT NULL,
    `forecast_horizon_min` INT NOT NULL DEFAULT 30 COMMENT '15 or 30 minutes forward',
    `predicted_demand` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `available_drivers` INT NOT NULL DEFAULT 0,
    `demand_supply_ratio` DECIMAL(5,2) NOT NULL DEFAULT 1.00,
    `surge_multiplier` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    `surge_reason` VARCHAR(255) NOT NULL DEFAULT 'Balanced demand and driver supply',
    `demand_level` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'low',
    `status_type` ENUM('surplus', 'balanced', 'shortage') NOT NULL DEFAULT 'balanced',
    `model_used` VARCHAR(100) NOT NULL DEFAULT 'GradientBoostingRegressor',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_zone_horizon` (`zone_id`, `forecast_horizon_min`),
    CONSTRAINT `fk_zdf_zone` FOREIGN KEY (`zone_id`) REFERENCES `zones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Proactive Repositioning Recommendations Table
CREATE TABLE IF NOT EXISTS `repositioning_recommendations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `driver_id` INT NOT NULL,
    `from_zone_id` INT NOT NULL,
    `to_zone_id` INT NOT NULL,
    `distance_km` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `expected_demand` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `surge_multiplier` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    `reason` VARCHAR(255) NOT NULL,
    `status` ENUM('pending', 'accepted', 'dismissed', 'completed') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_repo_driver_status` (`driver_id`, `status`),
    CONSTRAINT `fk_repo_driver` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_repo_from_zone` FOREIGN KEY (`from_zone_id`) REFERENCES `zones` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_repo_to_zone` FOREIGN KEY (`to_zone_id`) REFERENCES `zones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
